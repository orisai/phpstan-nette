<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\TraceHooks;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Compose\Values;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionClass;
use ReflectionMethod;
use function assert;
use function count;
use function in_array;
use function is_a;
use function is_int;
use function is_string;
use function spl_object_id;
use function strtolower;

// The component tree on the Nette model: a `new` of a container starts it with no children, the component model's
// operations (ComponentTree) add, remove and lazily read children, a read running the factory it needs first
// (callsBack()), and a container the trace loses sight of may hold any child from then on.
final class ComponentTreeTraceHooks implements TraceHooks
{

	private ReflectionProvider $reflectionProvider;

	private NetteModel $nette;

	/** @var array<string, bool> */
	private array $writes = [];

	public function __construct(ReflectionProvider $reflectionProvider, NetteModel $nette)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->nette = $nette;
	}

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return false;
	}

	// The component model's ArrayAccess trait is modelled in every class using it, nette/forms' containers included, and
	// nette/forms on an object of a class overriding none of its methods.
	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->models($target)
			|| ComponentTree::operation($target) !== null
			|| (FormFactories::claims($target) && !FormFactories::overridesPackage($receiver->getNativeReflection()));
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		if ($call->isPartialFunctionApplication()) {
			return null;
		}

		$operation = ComponentTree::operation($target);
		if ($operation === null && FormFactories::addsComponent($target)) {
			$operation = [ComponentTree::ADD, 1, 0, null];
			$state = $this->withResult($call, $frame, $state, $this->receiverIds($call, $frame, $state));
		} elseif ($operation === null && FormFactories::claims($target)) {
			return $this->formsCall($target, $call, $frame, $state);
		}

		if ($operation === null) {
			return $this->nette->boundaryCall($target, $call, $state);
		}

		[$kind, $nameAt, $componentAt, $throwAt] = $operation;
		$tree = self::tree($state);
		$parents = $this->parents($call, $frame, $state, $tree);
		if ($parents === []) {
			return null;
		}

		$args = $call->getArgs();
		$name = $nameAt === null || !isset($args[$nameAt]) ? null : $this->literalOf($args[$nameAt]->value, $frame);
		$component = $componentAt !== null && isset($args[$componentAt])
			? Values::of($args[$componentAt]->value, $frame, $state, $this)
			: [];
		$exact = count($parents) === 1;

		if ($kind === ComponentTree::ADD) {
			foreach ($parents as $parent => $_) {
				$tree = $name === null
					? $tree->withOpened($parent, ComponentTreeState::DYNAMIC_NAME)
					: $tree->withPresent($parent, $name, $component);
			}

			return [Flow::NEXT, $state->withDomain($tree)];
		}

		if ($kind === ComponentTree::REMOVE) {
			foreach ($parents as $parent => $_) {
				$tree = self::removed($tree, $parent, $component, $exact);
			}

			return [Flow::NEXT, $state->withDomain($tree)];
		}

		if ($name === null || ComponentTree::isJoined($name)) {
			if ($kind === ComponentTree::UNSET) {
				foreach ($parents as $parent => $_) {
					foreach ($tree->children($parent) as $child => $__) {
						$tree = $tree->withMaybeAbsent($parent, (string) $child);
					}
				}

				return [Flow::NEXT, $state->withDomain($tree)];
			}

			return null;
		}

		$returned = $state->local($frame->activation(), ValueId::result($call));
		$throwing = $kind === ComponentTree::READ
			&& ($throwAt === null || !self::isFalse($args[$throwAt] ?? null));
		$mayThrow = false;
		$throws = $exact;
		foreach ($parents as $parent => $class) {
			$read = ComponentTree::lazyRead(self::tree($state), $parent, $name, $class);
			if ($read === ComponentTree::FACTORY || $read === ComponentTree::OVERRIDDEN) {
				$throws = false;
				if ($returned !== []) {
					$tree = $tree->withPresent($parent, $name, $returned);
				} elseif ($tree->presence($parent, $name) !== Certainty::HAPPENS) {
					$tree = $read === ComponentTree::FACTORY
						? $tree->withPresent($parent, $name, [])
						: $tree->withOpened($parent, ComponentTreeState::OVERRIDE);
				}
			} elseif ($read === ComponentTree::NO_FACTORY) {
				$presence = $tree->presence($parent, $name);
				$mayThrow = $mayThrow || $presence !== Certainty::NEVER;
				$throws = $throws && $presence === Certainty::NEVER;
			} else {
				$throws = false;
			}

			if ($kind === ComponentTree::UNSET) {
				$tree = $exact ? $tree->withAbsent($parent, $name) : $tree->withMaybeAbsent($parent, $name);
			}
		}

		$changed = $state->withDomain($tree);
		if ($throwing && $throws) {
			return [Flow::THROW, $changed];
		}

		return $throwing && $mayThrow ? [Flow::THROW, $changed, $changed] : [Flow::NEXT, $changed];
	}

	// A method of nette/forms: a factory adds a new control of its class under the name and returns it, any other returns
	// its receiver where it declares so and changes no child.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}
	 */
	private function formsCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$factory = FormFactories::factory($target);
		if ($factory === null) {
			return [
				Flow::NEXT,
				FormFactories::returnsReceiver($target)
					? $this->withResult($call, $frame, $state, $this->receiverIds($call, $frame, $state))
					: $state,
			];
		}

		[$class, $name] = $factory;
		if (is_int($name)) {
			$args = $call->getArgs();
			$name = isset($args[$name]) ? $this->literalOf($args[$name]->value, $frame) : null;
		}

		$position = $call->name instanceof Identifier ? $call->name->getStartFilePos() : $call->getStartFilePos();
		$created = ValueId::allocation($class, $frame->getFile(), $position);
		$tree = self::tree($state);
		foreach ($this->parents($call, $frame, $state, $tree) as $parent => $_) {
			$tree = $name === null
				? $tree->withOpened($parent, ComponentTreeState::DYNAMIC_NAME)
				: $tree->withPresent($parent, $name, [$created => true]);
		}

		if (is_a($class, IContainer::class, true)) {
			$tree = $tree->withParent($created);
		}

		return [Flow::NEXT, $this->withResult($call, $frame, $state->withDomain($tree), [$created => true])];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array<string, true>
	 */
	private function receiverIds($call, Frame $frame, PathState $state): array
	{
		if ($call instanceof StaticCall) {
			return $call->class instanceof Name
				&& in_array(strtolower($call->class->toString()), ['parent', 'self', 'static'], true)
				? Values::thisOf($frame, $state)
				: [];
		}

		return Values::of($call->var, $frame, $state, $this);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param array<string, true> $ids
	 */
	private function withResult($call, Frame $frame, PathState $state, array $ids): PathState
	{
		return $ids === [] ? $state : $state->withLocal($frame->activation(), ValueId::result($call), $ids);
	}

	/**
	 * @param array<string, true> $component
	 */
	private static function removed(
		ComponentTreeState $tree,
		string $parent,
		array $component,
		bool $exact
	): ComponentTreeState
	{
		$matching = [];
		foreach ($tree->children($parent) as $name => [$presence, $held]) {
			if ($presence === Certainty::NEVER) {
				continue;
			}

			foreach ($component as $id => $_) {
				if (isset($held[$id])) {
					$matching[] = (string) $name;

					break;
				}
			}
		}

		if (
			$exact
			&& count($matching) === 1
			&& count($component) === 1
			&& $tree->held($parent, $matching[0]) === $component
		) {
			return $tree->withAbsent($parent, $matching[0]);
		}

		if ($component === []) {
			$matching = [];
			foreach ($tree->children($parent) as $name => $_) {
				$matching[] = (string) $name;
			}
		}

		foreach ($matching as $name) {
			$tree = $tree->withMaybeAbsent($parent, $name);
		}

		return $tree;
	}

	// The containers the call's receiver may be that the tree follows, with the class each dispatches on.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array<string, ReflectionClass<covariant object>>
	 */
	private function parents($call, Frame $frame, PathState $state, ComponentTreeState $tree): array
	{
		if ($call instanceof StaticCall) {
			$ids = $call->class instanceof Name
				&& in_array(strtolower($call->class->toString()), ['parent', 'self', 'static'], true)
				? Values::thisOf($frame, $state)
				: [];
		} else {
			$ids = Values::of($call->var, $frame, $state, $this);
		}

		$parents = [];
		foreach ($ids as $id => $_) {
			if (!$tree->tracks($id)) {
				continue;
			}

			$class = $this->classOf($id, $frame);
			if ($class !== null) {
				$parents[$id] = $class;
			}
		}

		return $parents;
	}

	/**
	 * @return ReflectionClass<covariant object>|null
	 */
	private function classOf(string $id, Frame $frame): ?ReflectionClass
	{
		if ($id === ValueId::ENTRY) {
			return $frame->getEntryClass()->getNativeReflection();
		}

		if (!ValueId::isAllocation($id) || !$this->reflectionProvider->hasClass(ValueId::allocatedClass($id))) {
			return null;
		}

		return $this->reflectionProvider->getClass(ValueId::allocatedClass($id))->getNativeReflection();
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$operation = $call->isPartialFunctionApplication() ? null : ComponentTree::operation($target);
		if (
			$operation === null
			|| $call instanceof StaticCall
			|| !in_array($operation[0], [ComponentTree::READ, ComponentTree::EXISTS, ComponentTree::UNSET], true)
		) {
			return [];
		}

		$first = $call->getArgs()[0] ?? null;
		$name = $first === null ? null : $this->literalOf($first->value, $frame);
		if ($name === null || ComponentTree::isJoined($name)) {
			return [];
		}

		$tree = self::tree($state);
		foreach ($this->parents($call, $frame, $state, $tree) as $parent => $class) {
			$read = ComponentTree::lazyRead($tree, $parent, $name, $class);
			if ($read === ComponentTree::FACTORY) {
				$factory = ContainerLazyRead::factoryMethodFor($name);
				assert($factory !== null);

				return [[$call->var, $factory, [new String_($name)], true]];
			}

			if ($read === ComponentTree::OVERRIDDEN) {
				return [[$call->var, 'createComponent', [new String_($name)], true]];
			}
		}

		return [];
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		if ($expr instanceof ArrayDimFetch && $expr->dim !== null) {
			$receiver = $expr->var;
			$name = $this->literalOf($expr->dim, $frame);
		} elseif (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'getcomponent'
			&& !$expr->isPartialFunctionApplication()
		) {
			$receiver = $expr->var;
			$first = $expr->getArgs()[0] ?? null;
			$name = $first === null ? null : $this->literalOf($first->value, $frame);
		} else {
			return $this->madeValue($expr, $frame, $state);
		}

		$tree = self::tree($state);
		if ($tree->isEmpty()) {
			return [];
		}

		if ($name !== null && ComponentTree::isJoined($name)) {
			$name = null;
		}

		$ids = [];
		foreach (Values::of($receiver, $frame, $state, $this) as $parent => $_) {
			if (!$tree->tracks($parent)) {
				continue;
			}

			if ($name !== null) {
				if ($tree->presence($parent, $name) === Certainty::NEVER) {
					continue;
				}

				$held = $tree->held($parent, $name);
				if ($held !== []) {
					$ids += $held;

					continue;
				}
			}

			$child = ComponentTree::childId($parent, $name);
			if ($child !== null) {
				$ids[$child] = true;
			}
		}

		return $ids;
	}

	/**
	 * @return array<string, true>
	 */
	private function madeValue(Expr $expr, Frame $frame, PathState $state): array
	{
		if (!$expr instanceof CallLike || $state->local($frame->activation(), ValueId::result($expr)) !== []) {
			return [];
		}

		$made = $this->madeId($expr, $frame);

		return $made !== null && self::tree($state)->tracks($made) ? [$made => true] : [];
	}

	public function holdsFields(string $id): bool
	{
		return ComponentTree::isChild($id);
	}

	public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
	{
		// A call that may create a container is followed into its body, where the children are added.
		if ($this->madeId($call, $frame) !== null) {
			return true;
		}

		$handed = [];
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$handed[] = $call->var;
		}

		if (!$call->isPartialFunctionApplication()) {
			foreach ($call->getArgs() as $arg) {
				$handed[] = $arg->value;
			}
		}

		$ids = [];
		foreach ($handed as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		foreach (Values::reachable($ids, $state) as $id => $_) {
			if (
				$id === ValueId::ENTRY
				|| ValueId::isAllocation($id)
				|| ComponentTree::isChild($id)
			) {
				return true;
			}
		}

		return false;
	}

	public function escaped(array $ids, Frame $frame, PathState $state): PathState
	{
		return self::opened($ids, $state);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return self::opened($ids, $state);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		$ids = [];
		foreach ($call->getHanded() as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		return self::opened($ids, $state);
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function opened(array $ids, PathState $state): PathState
	{
		$tree = self::tree($state);
		if ($tree->isEmpty()) {
			return $state;
		}

		foreach (Values::reachable($ids, $state) as $id => $_) {
			$tree = $tree->withOpened($id, ComponentTreeState::ESCAPED);
		}

		return $state->withDomain($tree);
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		return $this->declaredClassOf($receiver, $frame, 0);
	}

	public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
	{
		return null;
	}

	public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->terminates($receiver, $target);
	}

	public function mayTerminate(string $methodName): bool
	{
		return $this->nette->mayTerminate($methodName);
	}

	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		return $this->nette->condition($condition, $state);
	}

	public function allocation(
		New_ $call,
		ClassReflection $class,
		string $id,
		Frame $frame,
		PathState $state
	): ?PathState
	{
		if ($class->is(IContainer::class)) {
			return $state->withDomain(self::tree($state)->withParent($id));
		}

		return $class->is(IComponent::class) || $class->getNativeReflection()->getConstructor() === null
			? $state
			: null;
	}

	public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
	{
		return null;
	}

	public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
	{
		$made = $this->madeId($call, $frame);
		if ($made === null) {
			return $state;
		}

		return $state->withDomain(self::tree($state)->withParent($made, ComponentTreeState::UNREAD_CREATOR));
	}

	// The container a method call may return when its body is not entered: one of the class the call declares, opened.
	private function madeId(CallLike $call, Frame $frame): ?string
	{
		if (
			!($call instanceof MethodCall || $call instanceof NullsafeMethodCall)
			|| !$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
			|| in_array(strtolower($call->name->toString()), ['getcomponent', 'offsetget'], true)
		) {
			return null;
		}

		$class = $this->declaredClassOf($call, $frame, 0);
		if (
			$class === null
			|| !$class->is(IContainer::class)
			|| $this->createsModelled($call->var, $call->name->toString(), $frame)
		) {
			return null;
		}

		// An allocation for the core, which then knows its class and follows the bodies it is handed to; positioned at
		// the method name, so no `new` shares it.
		return ValueId::allocation($class->getName(), $frame->getFile(), $call->name->getStartFilePos());
	}

	// A factory of nette/forms the model answers creates the container itself.
	private function createsModelled(Expr $receiver, string $name, Frame $frame): bool
	{
		$owner = $this->declaredClassOf($receiver, $frame, 1);
		if ($owner === null || !$owner->getNativeReflection()->hasMethod($name)) {
			return false;
		}

		$method = $owner->getNativeReflection()->getMethod($name);

		return FormFactories::factory($method) !== null
			&& !FormFactories::overridesPackage($owner->getNativeReflection());
	}

	private function declaredClassOf(Expr $expr, Frame $frame, int $depth): ?ClassReflection
	{
		if ($expr instanceof Variable && $expr->name === 'this') {
			return $frame->getEntryClass();
		}

		if ($depth > ComponentTree::MAX_DEPTH) {
			return null;
		}

		if (
			($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch)
			&& $expr->name instanceof Identifier
		) {
			$owner = $this->declaredClassOf($expr->var, $frame, $depth + 1);
			$name = $expr->name->toString();
			if ($owner === null || !$owner->hasInstanceProperty($name)) {
				return null;
			}

			return self::singleClass($owner->getInstanceProperty($name, new OutOfClassScope())->getReadableType());
		}

		if (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
		) {
			$owner = $this->declaredClassOf($expr->var, $frame, $depth + 1);
			$name = $expr->name->toString();
			if ($owner === null || !$owner->hasMethod($name)) {
				return null;
			}

			$returned = TypeCombinator::removeNull(
				$owner->getMethod($name, new OutOfClassScope())->getVariants()[0]->getReturnType(),
			);

			return $returned instanceof StaticType ? $owner : self::singleClass($returned);
		}

		return null;
	}

	private static function singleClass(Type $type): ?ClassReflection
	{
		$classes = TypeCombinator::removeNull($type)->getObjectClassReflections();

		return count($classes) === 1 ? $classes[0] : null;
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	/**
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

	private static function tree(PathState $state): ComponentTreeState
	{
		$domain = $state->getDomain();
		assert($domain instanceof ComponentTreeState);

		return $domain;
	}

	// A literal name, also one handed down unchanged through the parameters of the bodies the trace entered
	// (`addText($name)` passing it on to `addComponent()`).
	private function literalOf(Expr $expr, Frame $frame, int $depth = 0): ?string
	{
		if ($expr instanceof String_) {
			return $expr->value;
		}

		if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			$class = strtolower($expr->class->toString());
			$reflection = in_array($class, ['self', 'static'], true)
				? $frame->getLexicalClass()
				: ($class === 'parent'
					? $frame->getLexicalClass()->getParentClass()
					: ($this->reflectionProvider->hasClass($expr->class->toString())
						? $this->reflectionProvider->getClass($expr->class->toString())
						: null));
			$native = $reflection === null ? null : $reflection->getNativeReflection();
			$value = $native !== null && $native->hasConstant($expr->name->toString())
				? $native->getConstant($expr->name->toString())
				: null;

			return is_string($value) ? $value : null;
		}

		if (
			!$expr instanceof Variable
			|| !is_string($expr->name)
			|| $depth >= ComponentTree::MAX_DEPTH
			|| $this->writes($frame->getNode(), $expr->name)
		) {
			return null;
		}

		$bound = $frame->boundParameter($expr->name);

		return $bound === null ? null : $this->literalOf($bound[0], $bound[1], $depth + 1);
	}

	// Whether a body may change what a variable of its own holds after it is bound.
	private function writes(FunctionLike $node, string $name): bool
	{
		$key = spl_object_id($node) . "\0" . $name;

		return $this->writes[$key] ??= (new NodeFinder())->findFirst(
			$node->getStmts() ?? [],
			static function (Node $inner) use ($name): bool {
				if ($inner instanceof Variable) {
					return !is_string($inner->name);
				}

				if ($inner instanceof Assign || $inner instanceof AssignRef || $inner instanceof AssignOp) {
					return self::names($inner->var, $name);
				}

				if ($inner instanceof Unset_) {
					foreach ($inner->vars as $var) {
						if (self::names($var, $name)) {
							return true;
						}
					}

					return false;
				}

				if ($inner instanceof Foreach_) {
					return self::names($inner->valueVar, $name)
						|| ($inner->keyVar !== null && self::names($inner->keyVar, $name));
				}

				if ($inner instanceof ClosureUse) {
					return $inner->byRef && $inner->var->name === $name;
				}

				return $inner instanceof Static_ || $inner instanceof Global_
					|| ($inner instanceof FuncCall && $inner->name instanceof Name
						&& in_array(strtolower($inner->name->toString()), ['extract', 'parse_str'], true));
			},
		) !== null;
	}

	private static function names(Expr $target, string $name): bool
	{
		if ($target instanceof Variable) {
			return $target->name === $name;
		}

		if ($target instanceof List_ || $target instanceof Array_) {
			foreach ($target->items as $item) {
				if ($item !== null && self::names($item->value, $name)) {
					return true;
				}
			}
		}

		return false;
	}

	private static function isFalse(?Arg $arg): bool
	{
		return $arg !== null && $arg->value instanceof ConstFetch && strtolower(
			$arg->value->name->toString(),
		) === 'false';
	}

}
