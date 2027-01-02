<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\Component as ModelComponent;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container as FormsContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Summary\BodyNodes;
use OriPhpstan\Trace\Summary\KeptItems;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast\String_ as StringCast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\BetterReflection\NodeCompiler\Exception\UnableToCompileNode;
use PHPStan\BetterReflection\Reflector\Exception\IdentifierNotFound;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\EnumCaseReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use function array_diff_key;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function assert;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_object;
use function is_string;
use function sha1;
use function spl_object_id;
use function strncmp;
use function strtolower;

/**
 * The component model's tree on one path, for any domain whose state carries it: the component model's operations and
 * nette/forms' factories add, remove and lazily read children; a container out of sight may hold any child.
 */
final class ComponentTreeModel
{

	/** Why a multiplier may give no child for a name, by what is known of its factory. */
	private const REASONS = [
		MultiplierFactories::NULLABLE => ComponentTreeState::NULLABLE,
		MultiplierFactories::UNKNOWN => ComponentTreeState::UNREAD_FACTORY,
	];

	private const MAX_NAMES = 8;

	private ReflectionProvider $reflectionProvider;

	private ?HierarchyOverrides $overrides;

	private bool $lazyReadsYieldLaterAdds;

	/** @var array<string, array{FunctionLike, bool}> */
	private array $itemWrites = [];

	/** @var array<string, array{FunctionLike, list<array{Expr, bool|null, list<int|string>}>|null}> */
	private array $definitions = [];

	/** @var array<int, array{Stmt, list<Assign>}> */
	private array $stores = [];

	private ?ExpressionTypes $types;

	private ?VendorBoundary $boundary;

	private EnumCases $enums;

	private MultiplierFactories $multipliers;

	/** @var array<string, array<string, true>> the names calls add to or remove from a container, '' for one not known */
	private array $changed = [];

	/** @var list<string> */
	private array $typedFiles = [];

	private ?ComponentAdds $adds;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		?HierarchyOverrides $overrides = null,
		bool $lazyReadsYieldLaterAdds = false,
		?ExpressionTypes $types = null,
		?VendorBoundary $boundary = null,
		?MethodSummaries $summaries = null,
		?ComponentAdds $adds = null
	)
	{
		$this->adds = $adds;
		// A lazy read on a container a method running after the constructor may have added the child to gives that
		// child: the factory runs only where the name is free.
		$this->reflectionProvider = $reflectionProvider;
		$this->overrides = $overrides;
		$this->lazyReadsYieldLaterAdds = $lazyReadsYieldLaterAdds;
		$this->types = $boundary === null ? null : $types;
		$this->boundary = $boundary;
		$this->enums = new EnumCases($reflectionProvider, $summaries);
		$this->multipliers = new MultiplierFactories($reflectionProvider);
	}

	/**
	 * What the trace keeps of the multipliers it creates.
	 */
	public function getMultipliers(): MultiplierFactories
	{
		return $this->multipliers;
	}

	/**
	 * The files PHPStan's types of the added names and the enums read depend on.
	 *
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return [...$this->typedFiles, ...$this->enums->getReadFiles(), ...$this->multipliers->getReadFiles()];
	}

	public static function tree(PathState $state): ComponentTreeState
	{
		$domain = $state->getDomain();
		assert($domain instanceof ComponentTreeHolder);

		return $domain->getComponentTree();
	}

	public static function withTree(PathState $state, ComponentTreeState $tree): PathState
	{
		$domain = $state->getDomain();
		assert($domain instanceof ComponentTreeHolder);

		return $domain->getComponentTree() === $tree ? $state : $state->withDomain($domain->withComponentTree($tree));
	}

	public static function holdsFields(string $id): bool
	{
		return $id === TemplateObject::ID || ComponentTree::isChild($id);
	}

	/**
	 * A container stored where the trace does not keep it is out of sight from there on, unless in a property of the
	 * traced object whose form is asked or an array local the core keeps by key.
	 *
	 * @param array<string, true> $kept
	 */
	public function stored(Stmt $stmt, Frame $frame, PathState $state, TraceHooks $hooks, array $kept = []): PathState
	{
		if (!$stmt instanceof Expression && !$stmt instanceof Return_) {
			return $state;
		}

		if ($frame->getNode() instanceof ArrowFunction) {
			$state = self::withArrowResult($stmt, $frame, $state, $hooks);
		}

		$stored = [];
		foreach ($this->stores($stmt) as $assign) {
			if (KeptItems::ofAssignment($assign, $frame->getNode())) {
				continue;
			}

			$held = self::held($assign->expr, $frame, $state, $hooks);
			if ($held === []) {
				continue;
			}

			$target = $assign->var;
			$tree = self::tree($state);
			$added = false;
			if ($target instanceof ArrayDimFetch) {
				foreach (Values::of($target->var, $frame, $state, $hooks) as $id => $_) {
					$added = $added || $tree->tracks($id);
				}
			}

			while ($target instanceof ArrayDimFetch) {
				$target = $target->var;
			}

			$keeps = $added
				|| ($target instanceof Variable && is_string($target->name) && $target === $assign->var)
				|| ($target === $assign->var && self::keepsProperty($target, $frame, $kept))
				|| (($target instanceof PropertyFetch || $target instanceof NullsafePropertyFetch)
					&& self::allHolders(Values::of($target->var, $frame, $state, $hooks)));
			if (!$keeps || $assign->expr instanceof Array_) {
				$stored += $held;
			}
		}

		return $stored === [] ? $state : self::opened($stored, $state);
	}

	/** What the expression of an arrow function gives is the result of the call running it. */
	private static function withArrowResult(Stmt $stmt, Frame $frame, PathState $state, TraceHooks $hooks): PathState
	{
		$function = $frame->getNode();
		$caller = $frame->getCaller();
		$call = $frame->getCall();

		return $function instanceof ArrowFunction
			&& $stmt instanceof Expression
			&& $stmt->expr === $function->expr
			&& $caller !== null
			&& $call !== null
				? self::withResult($call, $caller, $state, Values::of($function->expr, $frame, $state, $hooks))
				: $state;
	}

	/**
	 * @param array<string, true> $kept
	 */
	private static function keepsProperty(Expr $target, Frame $frame, array $kept): bool
	{
		return $target instanceof PropertyFetch
			&& !$frame->isForeign()
			&& !$frame->isFree()
			&& $target->var instanceof Variable
			&& $target->var->name === 'this'
			&& $target->name instanceof Identifier
			&& isset($kept[$target->name->toString()]);
	}

	/**
	 * The assignments of a statement that may store a value elsewhere than in a local.
	 *
	 * @param Expression|Return_ $stmt
	 * @return list<Assign>
	 */
	private function stores(Stmt $stmt): array
	{
		$known = $this->stores[spl_object_id($stmt)] ?? null;
		if ($known !== null && $known[0] === $stmt) {
			return $known[1];
		}

		$stores = [];
		foreach (BodyNodes::find([$stmt], static fn (Node $node): bool => $node instanceof Assign, true) as $assign) {
			if (
				$assign instanceof Assign
				&& (!$assign->var instanceof Variable || !is_string(
					$assign->var->name,
				) || $assign->expr instanceof Array_)
			) {
				$stores[] = $assign;
			}
		}

		$this->stores[spl_object_id($stmt)] = [$stmt, $stores];

		return $stores;
	}

	/**
	 * @return array<string, true>
	 */
	private static function held(Expr $expr, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if (!$expr instanceof Array_) {
			$ids = Values::of($expr, $frame, $state, $hooks);
			unset($ids[ValueId::ENTRY]);

			return $ids;
		}

		$ids = [];
		foreach ($expr->items as $item) {
			$ids += self::held($item->value, $frame, $state, $hooks);
		}

		return $ids;
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function allHolders(array $ids): bool
	{
		if ($ids === []) {
			return false;
		}

		foreach ($ids as $id => $_) {
			if (!ValueId::isHolder($id) && !self::holdsFields($id)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A container a `new` creates is followed from there on, holding no child.
	 */
	public static function allocated(ClassReflection $class, string $id, PathState $state): PathState
	{
		return $class->is(IContainer::class) ? self::withTree($state, self::tree($state)->withParent($id)) : $state;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState, 2?: PathState}|null
	 */
	public function boundaryCall(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): ?array
	{
		if ($call->isPartialFunctionApplication()) {
			return null; // @codeCoverageIgnore the core makes no call site of a partial application
		}

		$operation = ComponentTree::operation($target);
		if ($operation === null && FormFactories::addsComponent($target)) {
			$operation = [ComponentTree::ADD, 1, 0, null];
			$state = self::withResult($call, $frame, $state, self::receiverIds($call, $frame, $state, $hooks));
		} elseif ($operation === null && FormFactories::claims($target)) {
			return $this->formsCall($target, $call, $frame, $state, $hooks);
		}

		if ($operation === null) {
			return null; // @codeCoverageIgnore the hooks ask only for an operation, a component add or a forms call
		}

		[$kind, $nameAt, $componentAt, $throwAt] = $operation;
		$tree = self::tree($state);
		$parents = $this->parents($call, $frame, $state, $tree, $hooks);
		if ($parents === []) {
			// A container the tree does not follow may be the parent a guard proved.
			$weakened = $tree;
			foreach (in_array(
				$kind,
				[ComponentTree::REMOVE, ComponentTree::UNSET],
				true,
			) ? $tree->parents() : [] as $parent) {
				$weakened = $weakened->withGuardsWeakened($parent);
			}

			return $weakened === $tree ? null : [Flow::NEXT, self::withTree($state, $weakened)];
		}

		$args = $call->getArgs();
		$names = $nameAt === null || !isset($args[$nameAt])
			? null
			: ($kind === ComponentTree::ADD
				? $this->addedNames($args[$nameAt]->value, $frame, self::takesInteger($target))
				: $this->literalsOf(
					$args[$nameAt]->value,
					$frame,
					self::takesInteger($target),
				));
		$name = $names !== null && count($names) === 1 ? $names[0] : null;
		$component = $componentAt !== null && isset($args[$componentAt])
			? Values::of($args[$componentAt]->value, $frame, $state, $hooks)
			: [];
		$exact = count($parents) === 1 && count(self::receiverIds($call, $frame, $state, $hooks)) === 1;

		if ($kind === ComponentTree::ADD) {
			foreach ($parents as $parent => $_) {
				foreach ($names ?? [''] as $one) {
					$this->changed[$parent][$one] = true;
				}

				foreach ($names ?? [] as $one) {
					$this->keepAdd($parent, $one, $frame, $call);
					$held = $component === [] ? self::unknownChild($parent, $one) : $component;
					$tree = $exact && $name !== null
						? $tree->withPresent($parent, $one, $held)
						: $tree->withMaybePresent($parent, $one, $held);
				}

				if ($names === null) {
					$tree = $tree->withOpened($parent, ComponentTreeState::DYNAMIC_NAME);
				}
			}

			return [Flow::NEXT, self::withTree($state, $tree)];
		}

		if ($kind === ComponentTree::REMOVE) {
			foreach ($parents as $parent => $_) {
				$this->changed[$parent][''] = true;
				$tree = self::removed($tree, $parent, $component, $exact);
			}

			return [Flow::NEXT, self::withTree($state, $tree)];
		}

		if ($name === null || ComponentTree::isJoined($name)) {
			if ($kind === ComponentTree::UNSET) {
				foreach ($parents as $parent => $_) {
					$this->changed[$parent][''] = true;
					foreach ($tree->children($parent) as $child => $__) {
						$tree = $tree->withMaybeAbsent($parent, (string) $child);
					}
				}

				// A joined name removes a child of a child.
				foreach ($name === null ? [] : $tree->parents() as $parent) {
					$tree = $tree->withGuardsWeakened($parent);
				}

				return [Flow::NEXT, self::withTree($state, $tree)];
			}

			return $name === null ? null : self::heldPath($call, $name, $frame, $state, $hooks);
		}

		$returned = $state->local($frame->activation(), ValueId::result($call));
		$throwing = $kind === ComponentTree::READ
			&& ($throwAt === null || !self::isFalse($args[$throwAt] ?? null));
		$mayThrow = false;
		$throws = $exact;
		$held = $returned;
		foreach ($parents as $parent => $class) {
			$read = ComponentTree::lazyRead(self::tree($state), $parent, $name, $class);
			$noneReturned = false;
			$given = $read === ComponentTree::OVERRIDDEN && $class->getName() === Multiplier::class
				? $this->multipliers->givenIn($parent)
				: null;
			if ($read === ComponentTree::FACTORY || $read === ComponentTree::OVERRIDDEN) {
				$throws = false;
				$creates = $read === ComponentTree::FACTORY || $given !== null;
				// A factory that may return no component adds none: the read throws, a check finds none.
				$noneReturned = $creates
					&& $tree->presence($parent, $name) !== Certainty::HAPPENS
					&& ($given === null
						? self::factoryMayReturnNone($class, $name)
						: $given !== MultiplierFactories::ALWAYS);
				$mayThrow = $mayThrow || $noneReturned;
				$absentOnSome = $noneReturned && !$throwing;
				$later = $this->lazyReadsYieldLaterAdds
					&& $read === ComponentTree::FACTORY
					&& $tree->presence($parent, $name) !== Certainty::HAPPENS
					&& in_array(ComponentTreeState::LATER, $tree->openReasons($parent), true)
					&& !($parent === ValueId::ENTRY && self::inFinalConstructor($frame))
						? self::unknownChild($parent, $name)
						: [];
				if ($returned !== [] && $returned !== [ValueId::UNKNOWN => true]) {
					// A child some joined path holds is what the read gives there: the factory runs only where it is absent.
					$prior = isset($tree->children($parent)[$name]) ? $tree->held($parent, $name) : [];
					$tree = $absentOnSome
						? $tree->withMaybePresent($parent, $name, $returned + $prior + $later)
						: $tree->withPresent($parent, $name, $returned + $prior + $later);
					$held += $prior + $later;
				} elseif ($tree->presence($parent, $name) !== Certainty::HAPPENS) {
					$tree = $creates
						? ($absentOnSome
							? $tree->withMaybePresent($parent, $name, self::unknownChild($parent, $name))
							: $tree->withPresent($parent, $name, self::unknownChild($parent, $name)))
						: $tree->withOpened($parent, ComponentTreeState::OVERRIDE);
				}

				$standIn = $read === ComponentTree::FACTORY && $tree->presence($parent, $name) !== Certainty::NEVER
					? $this->standInFor($parent, $name, $class)
					: null;
				if ($standIn !== null) {
					$ids = [$standIn => true];
					$tree = $tree->withParent($standIn, ComponentTreeState::DECLARED);
					$prior = array_diff_key($tree->held($parent, $name), self::unknownChild($parent, $name));
					$tree = $absentOnSome
						? $tree->withMaybePresent($parent, $name, $prior + $ids)
						: $tree->withPresent($parent, $name, $prior + $ids);
					$held += $prior + $ids;
				}
			} elseif ($read === ComponentTree::NO_FACTORY) {
				$presence = $tree->presence($parent, $name);
				$mayThrow = $mayThrow || $presence !== Certainty::NEVER;
				$throws = $throws && $presence === Certainty::NEVER;
			} else {
				$throws = false;
			}

			if ($noneReturned && $given !== null && $given !== MultiplierFactories::ALWAYS) {
				$tree = $tree->withOpened($parent, self::REASONS[$given]);
			}

			if ($kind === ComponentTree::UNSET) {
				$this->changed[$parent][$name] = true;
				$tree = $tree->withGuardsWeakenedByRemoval($parent, $name);
				$tree = $exact ? $tree->withAbsent($parent, $name) : $tree->withMaybeAbsent($parent, $name);
			}
		}

		$changed = self::withResult($call, $frame, self::withTree($state, $tree), $held === $returned ? [] : $held);

		return $throwing && ($throws || $mayThrow) ? [Flow::THROW, $changed, $changed] : [Flow::NEXT, $changed];
	}

	/**
	 * A method returning an ancestor of its receiver (getParent(), lookup() of a class, a forms getForm()) returns the
	 * container holding a child the tree follows, else an unknown object; null for any other method or receiver.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	public function ancestorCall(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): ?PathState
	{
		if ($call->isPartialFunctionApplication()) {
			return null; // @codeCoverageIgnore the core makes no call site of a partial application
		}

		$declaring = $target->getDeclaringClass()->getName();
		$method = strtolower($target->getName());
		if ($declaring === ModelComponent::class && $method === 'getparent') {
			$type = false;
		} elseif ($declaring === ModelComponent::class && $method === 'lookup') {
			$type = $this->lookedUp($call->getArgs()[0]->value ?? null);
		} elseif (
			$method === 'getform'
			&& in_array($declaring, [BaseControl::class, FormsContainer::class], true)
		) {
			$type = Form::class;
		} else {
			return null;
		}

		$receivers = self::receiverIds($call, $frame, $state, $hooks);
		if ($receivers === []) {
			return null;
		}

		$tree = self::tree($state);
		$up = self::up($tree);

		if ($type === '') {
			$reached = $receivers;
			for ($at = $receivers; $at !== [];) {
				$next = [];
				foreach ($at as $id => $_) {
					foreach ($up[$id] ?? [] as $parent => $__) {
						if (!isset($reached[$parent]) && $parent !== ValueId::UNKNOWN) {
							$reached[$parent] = $next[$parent] = true;
						}
					}
				}

				$at = $next;
			}

			$opened = $tree;
			foreach ($reached as $id => $_) {
				if (!isset($receivers[$id]) && $tree->tracks($id)) {
					$opened = $opened->withOpened($id, ComponentTreeState::ESCAPED);
				}
			}

			return $opened === $tree ? null : self::withTree($state, $opened);
		}

		$result = [];
		$known = false;
		foreach ($receivers as $receiver => $_) {
			$found = $this->ancestors($receiver, $type, $up, $frame);
			$known = $known || $found !== [ValueId::UNKNOWN => true];
			$result += $found;
		}

		return $known ? self::withResult($call, $frame, $state, $result) : null;
	}

	/**
	 * The nearest ancestor of the class of each object, as the state's tree holds it: unknown where an object is held
	 * on some paths only, by a slot that may hold another one, or by nothing the tree follows.
	 *
	 * @param array<string, true> $ids
	 * @param class-string $type
	 * @return array<string, true>
	 */
	public function ancestorsOfClass(PathState $state, array $ids, string $type, Frame $frame): array
	{
		$up = self::up(self::tree($state));
		$found = [];
		foreach ($ids as $id => $_) {
			$found += $this->ancestors($id, $type, $up, $frame);
		}

		return $found;
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	private static function up(ComponentTreeState $tree): array
	{
		$up = [];
		foreach ($tree->parents() as $parent) {
			foreach ($tree->children($parent) as [$presence, $held]) {
				if ($presence === Certainty::NEVER) {
					continue;
				}

				foreach ($held as $child => $_) {
					$up[$child][$parent] = true;
					if ($presence !== Certainty::HAPPENS || count($held) > 1) {
						$up[$child][ValueId::UNKNOWN] = true;
					}
				}
			}
		}

		return $up;
	}

	/**
	 * @param class-string|false $type
	 * @param array<string, array<string, true>> $up
	 * @return array<string, true>
	 */
	private function ancestors(string $id, $type, array $up, Frame $frame): array
	{
		$found = [];
		$visited = [$id => true];
		$at = $up[$id] ?? [ValueId::UNKNOWN => true];
		while ($at !== []) {
			$next = [];
			foreach ($at as $parent => $_) {
				if ($parent === ValueId::UNKNOWN) {
					$found[ValueId::UNKNOWN] = true;

					continue;
				}

				if ($type === false) {
					$found[$parent] = true;

					continue;
				}

				$class = $this->classOf($parent, $frame);
				if ($class === null) {
					$found[ValueId::UNKNOWN] = true;
				} elseif ($class->getName() !== $type && !$class->isSubclassOf($type)) {
					if (isset($visited[$parent])) {
						continue;
					}

					$visited[$parent] = true;
					$next += $up[$parent] ?? [ValueId::UNKNOWN => true];
				} else {
					$found[$parent] = true;
				}
			}

			$at = $next;
		}

		return $found;
	}

	/**
	 * @return class-string|'' the class a lookup() names, '' for the root or one the trace cannot read
	 */
	private function lookedUp(?Expr $expr): string
	{
		if (
			!$expr instanceof ClassConstFetch
			|| !$expr->class instanceof Name
			|| !$expr->name instanceof Identifier
			|| strtolower($expr->name->toString()) !== 'class'
		) {
			return '';
		}

		$name = strtolower($expr->class->toString());
		if ($name === 'self' || $name === 'static') {
			return '';
		}

		$class = $expr->class->toString();

		if (!$this->reflectionProvider->hasClass($class)) {
			return '';
		}

		return $this->reflectionProvider->getClass($class)->getName();
	}

	/**
	 * A method of nette/forms: a factory adds a new control of its class under the name and returns it, any other
	 * returns its receiver where it declares so and changes no child.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}
	 */
	private function formsCall(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): array
	{
		$factory = FormFactories::factory($target);
		if ($factory === null) {
			return [
				Flow::NEXT,
				FormFactories::returnsReceiver($target)
					? self::withResult($call, $frame, $state, self::receiverIds($call, $frame, $state, $hooks))
					: $state,
			];
		}

		return $this->created($factory[0], $factory[1], $call, $frame, $state, $hooks);
	}

	/**
	 * The trace runs the constructor of a final class: no code ran on the object before it.
	 */
	private static function inFinalConstructor(Frame $frame): bool
	{
		$root = $frame;
		while ($root->getCaller() !== null) {
			$root = $root->getCaller();
		}

		return strtolower($root->getMethodName()) === '__construct' && $root->getEntryClass()->isFinal();
	}

	/**
	 * The factory of the name declares a return that may be no component (none declared, a nullable one, void).
	 *
	 * @param ReflectionClass<covariant object> $class
	 */
	private static function factoryMayReturnNone(ReflectionClass $class, string $name): bool
	{
		$factory = ContainerLazyRead::factoryMethodFor($name);
		if ($factory === null || !$class->hasMethod($factory)) {
			return true; // @codeCoverageIgnore asked only for a name whose factory the class declares
		}

		$type = $class->getMethod($factory)->getReturnType();

		return $type === null
			|| $type->allowsNull()
			|| ($type instanceof ReflectionNamedType && in_array(
				strtolower($type->getName()),
				['void', 'never'],
				true,
			));
	}

	/**
	 * The stand-in for the container a subclass's own factory creates, null where none is asked for or the factory
	 * declares no one container class.
	 *
	 * @param ReflectionClass<covariant object> $class
	 */
	private function standInFor(string $parent, string $name, ReflectionClass $class): ?string
	{
		$factory = ContainerLazyRead::factoryMethodFor($name);
		if (
			$this->adds === null
			|| !$this->adds->standsInFor($parent)
			|| $factory === null
			|| !$this->reflectionProvider->hasClass($class->getName())
		) {
			return null;
		}

		$method = $this->reflectionProvider->getClass($class->getName())->getNativeMethod($factory);
		$file = $method->getDeclaringClass()->getFileName();
		if ($file !== null) {
			$this->typedFiles[] = $file;
		}

		$declared = TypeCombinator::removeNull($method->getVariants()[0]->getReturnType())->getObjectClassReflections();
		if (count($declared) !== 1 || !$declared[0]->is(IContainer::class)) {
			return null;
		}

		$standIn = ValueId::allocation($declared[0]->getName(), $name . ' of ' . sha1($parent), 0);
		$this->adds->stoodIn($standIn);

		return $standIn;
	}

	/**
	 * A child whose object the trace does not know, named for its parent and name, so a join with a path holding a known
	 * object keeps that it may be another one.
	 *
	 * @return array<string, true>
	 */
	private static function unknownChild(string $parent, string $name): array
	{
		$child = ComponentTree::childId($parent, $name);

		return $child === null ? [] : [$child => true];
	}

	/**
	 * A factory an area declares: a new child of its class under the name, returned.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}
	 */
	public function factoryCall(
		ContainerFactory $factory,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): array
	{
		return $this->created($factory->getClass(), $factory->getNameArgument(), $call, $frame, $state, $hooks);
	}

	/**
	 * @param class-string $class
	 * @param int|string $name
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}
	 */
	private function created(string $class, $name, $call, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if ($call->isPartialFunctionApplication()) {
			return [Flow::NEXT, $state]; // @codeCoverageIgnore the core makes no call site of a partial application
		}

		$args = $call->getArgs();
		$names = is_int($name)
			? (isset($args[$name]) ? $this->addedNames($args[$name]->value, $frame, false) : null)
			: [$name];

		$position = $call->name instanceof Identifier ? $call->name->getStartFilePos() : $call->getStartFilePos();
		$created = ValueId::allocation($class, $frame->getFile(), $position, false, $frame);
		$tree = self::tree($state);
		$parents = $this->parents($call, $frame, $state, $tree, $hooks);
		$exact = count($parents) === 1 && count(self::receiverIds($call, $frame, $state, $hooks)) === 1;
		$single = $exact && $names !== null && count($names) === 1;
		foreach ($parents as $parent => $_) {
			foreach ($names ?? [] as $one) {
				$this->keepAdd($parent, $one, $frame, $call);
				$tree = $single
					? $tree->withPresent($parent, $one, [$created => true])
					: $tree->withMaybePresent($parent, $one, [$created => true]);
			}

			if ($names === null) {
				$tree = $tree->withOpened($parent, ComponentTreeState::DYNAMIC_NAME);
			}
		}

		if (
			$this->reflectionProvider->hasClass($class)
			&& $this->reflectionProvider->getClass($class)->is(IContainer::class)
		) {
			$tree = $tree->withParent($created);
			if ($this->adds !== null) {
				$this->adds->created($created, $frame);
			}
		}

		return [Flow::NEXT, self::withResult($call, $frame, self::withTree($state, $tree), [$created => true])];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function keepAdd(string $parent, string $name, Frame $frame, $call): void
	{
		if ($this->adds !== null) {
			$this->adds->add($parent, $name, $frame, $call);
		}
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array<string, true>
	 */
	private static function receiverIds($call, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if ($call instanceof StaticCall) {
			return $call->class instanceof Name
				&& in_array(strtolower($call->class->toString()), ['parent', 'self', 'static'], true)
				? Values::thisOf($frame, $state)
				: [];
		}

		return Values::of($call->var, $frame, $state, $hooks);
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function withResult(CallLike $call, Frame $frame, PathState $state, array $ids): PathState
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

	/**
	 * The containers the call's receiver may be that the tree follows, with the class each dispatches on.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array<string, ReflectionClass<covariant object>>
	 */
	private function parents($call, Frame $frame, PathState $state, ComponentTreeState $tree, TraceHooks $hooks): array
	{
		if ($call instanceof StaticCall) {
			$ids = $call->class instanceof Name
				&& in_array(strtolower($call->class->toString()), ['parent', 'self', 'static'], true)
				? Values::thisOf($frame, $state)
				: [];
		} elseif (self::writesArrayProperty($call, $frame)) {
			// The offset of an array of components is written, no child of one of them.
			return [];
		} else {
			$ids = Values::of($call->var, $frame, $state, $hooks);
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
	 * Whether the call stands for a write of an offset of a property declared an array.
	 *
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function writesArrayProperty($call, Frame $frame): bool
	{
		if (
			!$call->name instanceof Identifier
			|| !in_array($call->name->toLowerString(), ['offsetset', 'offsetunset'], true)
			|| !$call->var instanceof PropertyFetch
			|| !$call->var->var instanceof Variable
			|| $call->var->var->name !== 'this'
			|| !$call->var->name instanceof Identifier
		) {
			return false;
		}

		$class = $frame->getLexicalClass();
		$name = $call->var->name->toString();

		return $class->hasNativeProperty($name)
			&& $class->getNativeProperty($name)->getReadableType()->isArray()->yes();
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

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return list<array{0: Expr, 1: string, 2?: list<Expr>, 3?: bool}>
	 */
	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state, TraceHooks $hooks): array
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
		$name = $first === null ? null : $this->literalOf($first->value, $frame, self::takesInteger($target));
		if ($name === null || ComponentTree::isJoined($name)) {
			return [];
		}

		$tree = self::tree($state);
		foreach ($this->parents($call, $frame, $state, $tree, $hooks) as $parent => $class) {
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

	/**
	 * The one object a read of a child by a literal name is on every path, on the container the receiver is: the child
	 * the container holds on every path where that is a single object.
	 */
	public function heldChildOf(Expr $expr, string $parent, Frame $frame, PathState $state): ?string
	{
		$read = $this->childRead($expr, $frame);
		if ($read === null || $read[1] === null || ComponentTree::isJoined($read[1])) {
			return null;
		}

		$tree = self::tree($state);
		if ($tree->presence($parent, $read[1]) !== Certainty::HAPPENS) {
			return null;
		}

		$held = $tree->held($parent, $read[1]);

		return count($held) === 1 ? array_key_first($held) : null;
	}

	/**
	 * @return array{Expr, string|null}|null the receiver and the literal name of a read of a child (`$c['x']`,
	 *   `getComponent('x')`, `offsetGet('x')`), the name null where it is no literal; null for an expression that is no
	 *   read of a child
	 */
	public function childRead(Expr $expr, Frame $frame): ?array
	{
		if ($expr instanceof ArrayDimFetch && $expr->dim !== null) {
			return [$expr->var, $this->literalOf($expr->dim, $frame, true)];
		}

		if (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
			&& in_array(strtolower($expr->name->toString()), ['getcomponent', 'offsetget'], true)
			&& !$expr->isPartialFunctionApplication()
		) {
			$first = $expr->getArgs()[0] ?? null;

			return [$expr->var, $first === null || $first->unpack ? null : $this->literalOf($first->value, $frame)];
		}

		return null;
	}

	/**
	 * The objects a read of a child may be.
	 *
	 * @return array<string, true>|null null for an expression that is no read of a child
	 */
	public function childValue(Expr $expr, Frame $frame, PathState $state, TraceHooks $hooks): ?array
	{
		if ($expr instanceof ArrayDimFetch && $expr->dim !== null) {
			$receiver = $expr->var;
			$name = $this->literalOf($expr->dim, $frame, true);
		} elseif (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
			&& in_array(strtolower($expr->name->toString()), ['getcomponent', 'offsetget'], true)
			&& !$expr->isPartialFunctionApplication()
		) {
			$receiver = $expr->var;
			$first = $expr->getArgs()[0] ?? null;
			$name = $first === null ? null : $this->literalOf($first->value, $frame);
		} else {
			return null;
		}

		$tree = self::tree($state);
		if ($name !== null && ComponentTree::isJoined($name)) {
			$name = null;
		}

		$ids = [];
		$children = [];
		$parents = Values::of($receiver, $frame, $state, $hooks);
		$unfollowed = $name !== null && $this->adds !== null && $this->adds->followsUnknown();
		foreach ($parents === [] && $unfollowed ? [ValueId::UNKNOWN => true] : $parents as $parent => $_) {
			$child = $unfollowed ? ComponentTree::childId($parent, $name) : null;
			if (!$tree->tracks($parent)) {
				if ($child !== null) {
					$children[$child] = true;
				}

				continue;
			}

			if ($name !== null) {
				if ($tree->presence($parent, $name) === Certainty::NEVER) {
					if ($child !== null) {
						$children[$child] = true;
					} else {
						$ids[ValueId::UNKNOWN] = true;
					}

					continue;
				}

				$held = $tree->held($parent, $name);
				if ($held !== []) {
					$ids += $held;

					continue;
				}
			}

			$unnamed = $name === null && $this->adds !== null ? $this->adds->unnamedOf($parent) : null;
			$child = $unnamed !== null && $tree->tracks($unnamed) ? $unnamed : ComponentTree::childId($parent, $name);
			if ($child !== null) {
				$ids[$child] = true;
			}
		}

		if ($children !== []) {
			$ids[$this->adds->oneOfUnfollowed(array_keys($children))] = true;
		}

		return $ids;
	}

	/**
	 * What a read of a child by a literal name finds on the path before it runs; UNKNOWN for a receiver the tree does
	 * not follow.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{Certainty::*, list<string>, bool, string, bool|null, bool}|null whether each container the receiver
	 *   may be holds the child once the lazy read has run, the reasons one may hold children the path does not name,
	 *   whether the receiver is the traced object alone and the path did nothing under the name (the class answers that
	 *   read), the name, whether the read creates the child whatever its name, null where the receiver may be no
	 *   multiplier the trace created, and whether a call the trace read adds or removes a child of the name; null for a
	 *   call that reads no named child
	 */
	public function readPresence(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): ?array
	{
		$operation = $call->isPartialFunctionApplication() ? null : ComponentTree::operation($target);
		if (
			$operation === null
			|| !in_array($operation[0], [ComponentTree::READ, ComponentTree::EXISTS], true)
			|| $call instanceof StaticCall
		) {
			return null;
		}

		$first = $call->getArgs()[0] ?? null;
		$name = $first === null || $first->unpack
			? null
			: $this->literalOf(
				$first->value,
				$frame,
				self::takesInteger($target),
			);
		if ($name === null) {
			return null;
		}

		$tree = self::tree($state);
		$ids = Values::of($call->var, $frame, $state, $hooks);
		$segment = $name;
		if (ComponentTree::isJoined($name)) {
			$hops = self::hops($name, $ids, $tree);
			if ($hops === null) {
				return [Certainty::UNKNOWN, [], false, $name, null, false];
			}

			[$ids, $segment] = $hops;
		}

		$creates = $this->multipliers->createEveryChild($ids);
		$changed = false;
		foreach ($ids as $id => $_) {
			$changed = $changed || isset($this->changed[$id][$segment]) || isset($this->changed[$id]['']);
		}

		/** @var Certainty::*|null $presence */
		$presence = null;
		$reasons = [];
		$onThis = !ComponentTree::isJoined($name);
		foreach ($ids as $id => $_) {
			$class = $tree->tracks($id) ? $this->classOf($id, $frame) : null;
			if ($class === null) {
				return [Certainty::UNKNOWN, [], false, $name, $creates, $changed];
			}

			$reason = null;
			$factory = ContainerLazyRead::factoryOf($class, $segment);
			if ($class->getName() === Multiplier::class) {
				$reason = self::REASONS[$this->multipliers->givenIn($id)] ?? null;
				$factory = $reason === null ? Certainty::HAPPENS : Certainty::UNKNOWN;
			}

			$held = ContainerLazyRead::holdsChildAfterRead($segment, $tree->presence($id, $segment), $factory);
			$presence = $presence === null || $presence === $held ? $held : Certainty::MAYBE;
			// A name the path took out or a check found absent is absent whatever else the container may hold.
			$taken = $held === Certainty::NEVER && isset($tree->children($id)[$segment]);
			foreach ($taken || $reason !== null ? [] : $tree->openReasons($id) as $open) {
				$reasons[$open] = true;
			}

			if ($factory === Certainty::UNKNOWN) {
				$reasons[$reason ?? ComponentTreeState::OVERRIDE] = true;
			}

			$onThis = $onThis && $id === ValueId::ENTRY && !isset($tree->children($id)[$segment]);
		}

		return $presence === null
			? [Certainty::UNKNOWN, [], false, $name, $creates, $changed]
			: [$presence, array_keys($reasons), $onThis, $name, $creates, $changed];
	}

	/**
	 * A joined name (`a-b`) the receiver holds every hop of on the path: the read runs no factory and gives what the
	 * last hop holds.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}|null null where a hop may not be held
	 */
	private static function heldPath($call, string $name, Frame $frame, PathState $state, TraceHooks $hooks): ?array
	{
		if ($call instanceof StaticCall) {
			return null;
		}

		$tree = self::tree($state);
		$hops = self::hops($name, Values::of($call->var, $frame, $state, $hooks), $tree);
		if ($hops === null) {
			return null;
		}

		$held = [];
		foreach ($hops[0] as $parent => $_) {
			$last = $tree->held($parent, $hops[1]);
			if ($tree->presence($parent, $hops[1]) !== Certainty::HAPPENS || $last === []) {
				return null;
			}

			$held += $last;
		}

		return [Flow::NEXT, self::withResult($call, $frame, $state, $held)];
	}

	/**
	 * The containers the last segment of a name is read on, from the objects the receiver may be, and that segment:
	 * every hop before it held on the path by each container the tree follows.
	 *
	 * @param array<string, true> $ids
	 * @return array{non-empty-array<string, true>, string}|null null where one may not be
	 */
	private static function hops(string $name, array $ids, ComponentTreeState $tree): ?array
	{
		$segments = explode('-', $name);
		$last = array_pop($segments);
		foreach ($segments as $segment) {
			$next = [];
			foreach ($ids as $id => $_) {
				$held = $tree->held($id, $segment);
				if (!$tree->tracks($id) || $tree->presence($id, $segment) !== Certainty::HAPPENS || $held === []) {
					return null;
				}

				$next += $held;
			}

			$ids = $next;
		}

		return $ids === [] || $last === '' ? null : [$ids, $last];
	}

	/**
	 * The objects an offsetUnset() of a literal name takes out of the containers its receiver may be, after the lazy
	 * read it starts with.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{array<string, true>, bool}|null the objects and whether it is one object every path held there;
	 *   null for a call that unsets no named child
	 */
	public function unsetChildren(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): ?array
	{
		$operation = ComponentTree::operation($target);
		if ($operation === null || $operation[0] !== ComponentTree::UNSET || $call->isPartialFunctionApplication()) {
			return null;
		}

		$first = $call->getArgs()[0] ?? null;
		$name = $first === null ? null : $this->literalOf($first->value, $frame, self::takesInteger($target));
		if ($name === null || ComponentTree::isJoined($name)) {
			return null;
		}

		$tree = self::tree($state);
		$parents = $this->parents($call, $frame, $state, $tree, $hooks);
		$returned = $state->local($frame->activation(), ValueId::result($call));
		$objects = [];
		$certain = count($parents) === 1;
		foreach ($parents as $parent => $class) {
			$read = ComponentTree::lazyRead($tree, $parent, $name, $class);
			$objects += $tree->held($parent, $name);
			if ($read === ComponentTree::FACTORY || $read === ComponentTree::OVERRIDDEN) {
				$objects += $returned;
				$certain = $certain && $returned !== [];
			} elseif ($read === ComponentTree::NO_FACTORY) {
				$certain = false;
			}
		}

		return [$objects, $certain && count($objects) === 1];
	}

	/**
	 * The children a foreach over getComponents() of a followed container yields: each the path may hold, and an
	 * unknown child where the container is open; empty for anything else, a deep or filtered iteration too.
	 *
	 * @return array<string, true>
	 */
	public function iteratedChildren(Expr $expr, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if (
			!($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			|| !$expr->name instanceof Identifier
			|| strtolower($expr->name->toString()) !== 'getcomponents'
			|| $expr->isPartialFunctionApplication()
		) {
			return [];
		}

		foreach ($expr->getArgs() as $index => $arg) {
			if ($index > 0 || $arg->name !== null || $arg->unpack || !self::isFalse($arg)) {
				return [];
			}
		}

		$tree = self::tree($state);
		$ids = [];
		foreach ($this->parents($expr, $frame, $state, $tree, $hooks) as $parent => $class) {
			if (
				!$class->hasMethod('getComponents')
				|| $class->getMethod('getComponents')->getDeclaringClass()->getName() !== Container::class
			) {
				return [];
			}

			foreach ($tree->children($parent) as $name => [$presence, $held]) {
				if ($presence === Certainty::NEVER) {
					continue;
				}

				$child = $held === [] ? ComponentTree::childId($parent, (string) $name) : null;
				$ids += $held + ($child === null ? [] : [$child => true]);
			}

			$unnamed = $tree->openReasons($parent) === [] ? null : ComponentTree::childId($parent, null);
			if ($unnamed !== null) {
				$ids[$unnamed] = true;
			}
		}

		return $ids;
	}

	/**
	 * @param array<string, true> $ids
	 */
	public static function opened(array $ids, PathState $state): PathState
	{
		$tree = self::tree($state);
		$reachable = Values::reachable($ids, $state);
		foreach ($reachable as $id => $_) {
			$tree = $tree->withOpened($id, ComponentTreeState::ESCAPED);
		}

		return self::withTree($state, $tree->withGuardsOfWeakened($reachable));
	}

	/**
	 * The path entering code on the outcome of a check of a child by a literal name on the one container the receiver
	 * is; null where the tree holds the other outcome for certain, unchanged for any other condition.
	 */
	public function assumed(
		Expr $condition,
		bool $outcome,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): ?PathState
	{
		$checked = $this->checkedChild($condition, $outcome);
		if ($checked === null) {
			return $state;
		}

		[$read, $present, $comparedRead] = $checked;
		$child = $this->childRead($read, $frame);
		if ($child === null || $child[1] === null || ComponentTree::isJoined($child[1])) {
			return $state;
		}

		$tree = self::tree($state);
		$parents = Values::of($child[0], $frame, $state, $hooks);
		$parent = count($parents) === 1 ? array_key_first($parents) : null;
		if ($parent === null || !$tree->tracks($parent)) {
			return $state;
		}

		// `$c['x']` compared with null: offsetGet() of a component container throws or gives a component, never null.
		if ($comparedRead) {
			return $present || !$this->offsetGetGivesNoNull($parent, $frame) ? $state : null;
		}

		$name = $child[1];
		$presence = $tree->presence($parent, $name);
		if ($presence === ($present ? Certainty::NEVER : Certainty::HAPPENS)) {
			return null;
		}

		if ($presence === ($present ? Certainty::HAPPENS : Certainty::NEVER)) {
			return $state;
		}

		// An open container may hold an object the path does not know under the name.
		$held = $tree->held($parent, $name);
		if ($held === [] || $tree->openReasons($parent) !== []) {
			$held += self::unknownChild($parent, $name);
		}

		return self::withTree($state, $present
			? $tree->withPresent($parent, $name, $held)
			: $tree->withAbsent($parent, $name));
	}

	/**
	 * The read of a child a condition checks.
	 *
	 * @return array{Expr, bool, bool}|null the read, whether the outcome holds the child present and whether it is a
	 *   read that throws for a missing child compared with null; null for null outcomes (`instanceof` false) and any
	 *   other condition
	 */
	private function checkedChild(Expr $condition, bool $outcome): ?array
	{
		if ($condition instanceof Assign) {
			$condition = $condition->expr;
		}

		if (
			$condition instanceof Isset_
			&& count($condition->vars) === 1
			&& $condition->vars[0] instanceof ArrayDimFetch
		) {
			return [$condition->vars[0], $outcome, false];
		}

		if (
			$condition instanceof MethodCall
			&& $condition->name instanceof Identifier
			&& $condition->name->toLowerString() === 'offsetexists'
			&& !$condition->isPartialFunctionApplication()
			&& isset($condition->getArgs()[0])
			&& !$condition->getArgs()[0]->unpack
		) {
			return [new ArrayDimFetch($condition->var, $condition->getArgs()[0]->value), $outcome, false];
		}

		if (self::isNonThrowingRead($condition)) {
			return [$condition, $outcome, false];
		}

		if ($condition instanceof Instanceof_) {
			return $outcome && self::isNonThrowingRead($condition->expr) ? [$condition->expr, true, false] : null;
		}

		if (
			$condition instanceof Identical
			|| $condition instanceof NotIdentical
			|| $condition instanceof Equal
			|| $condition instanceof NotEqual
		) {
			$read = self::isNull($condition->right)
				? $condition->left
				: (self::isNull($condition->left) ? $condition->right : null);
			$read = $read instanceof Assign ? $read->expr : $read;
			if ($read === null || (!self::isNonThrowingRead($read) && !$read instanceof ArrayDimFetch)) {
				return null;
			}

			$null = $condition instanceof Identical || $condition instanceof Equal ? $outcome : !$outcome;

			return [$read, !$null, $read instanceof ArrayDimFetch];
		}

		return null;
	}

	/**
	 * The class of the container declares offsetGet() returning no null (the component model's ArrayAccess), which
	 * every subclass keeps (a covariant return).
	 */
	private function offsetGetGivesNoNull(string $parent, Frame $frame): bool
	{
		$class = $this->classOf($parent, $frame);
		if ($class === null || !$class->isSubclassOf(Container::class) || !$class->hasMethod('offsetGet')) {
			return false;
		}

		$type = $class->getMethod('offsetGet')->getReturnType();

		return $type !== null && !$type->allowsNull();
	}

	/**
	 * `getComponent($name, false)`: null for a child it does not hold.
	 */
	private static function isNonThrowingRead(Expr $expr): bool
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === 'getcomponent'
			&& !$expr->isPartialFunctionApplication()
			&& count($expr->getArgs()) === 2
			&& !$expr->getArgs()[0]->unpack
			&& $expr->getArgs()[1]->name === null
			&& self::isFalse($expr->getArgs()[1]);
	}

	private static function isNull(Expr $expr): bool
	{
		return $expr instanceof ConstFetch && $expr->name->toLowerString() === 'null';
	}

	/**
	 * A literal name: a string, a class constant or a concatenation of them, a parameter handed one down unchanged
	 * through the bodies the trace entered, or a local every write of which gives one; null for several.
	 */
	private function literalOf(Expr $expr, Frame $frame, bool $integer = false): ?string
	{
		$names = $this->literalsOf($expr, $frame, $integer);

		return $names !== null && count($names) === 1 ? $names[0] : null;
	}

	/**
	 * The names an add may give its child: the literal names of the argument, else in first-party code the constant
	 * strings PHPStan types it as, at most MAX_NAMES.
	 *
	 * @return list<string>|null
	 */
	private function addedNames(Expr $expr, Frame $frame, bool $integer): ?array
	{
		$names = $this->literalsOf($expr, $frame, $integer);
		if (
			$names !== null
			|| $this->types === null
			|| $this->boundary === null
			|| !$this->boundary->isFirstParty($frame->getStandingFile())
			|| !$this->typable($expr, $frame, false, 0)
		) {
			return $names;
		}

		$read = [];
		$type = $this->types->typeOf($expr, $frame, $read);
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		if (!$type->isConstantScalarValue()->yes()) {
			return null;
		}

		$names = [];
		foreach ($type->getConstantScalarValues() as $value) {
			if (!is_string($value) && !($integer && is_int($value))) {
				return null;
			}

			$names[(string) $value] = true;
		}

		$names = array_keys($names);

		return $names === [] || count($names) > self::MAX_NAMES ? null : array_map('strval', $names);
	}

	/**
	 * Whether PHPStan's type of the expression is taken: each local it reads is an unchanged parameter or one written
	 * only by plain assignments or foreach over such expressions, its items unwritten (precise: unreferenced).
	 */
	private function typable(Expr $expr, Frame $frame, bool $iterated, int $depth, bool $precise = false): bool
	{
		if ($depth >= ComponentTree::MAX_DEPTH) {
			return false;
		}

		$node = $frame->getNode();
		foreach (BodyNodes::find(
			[$expr],
			static fn (Node $inner): bool => $inner instanceof Variable,
			true,
		) as $variable) {
			assert($variable instanceof Variable);
			if (!is_string($variable->name)) {
				return false;
			}

			$name = $variable->name;
			if ($name === 'this') {
				continue;
			}

			$bound = $frame->boundLocal($name);
			if ($bound !== null) {
				if (!$this->typable($bound, $frame, $iterated, $depth + 1, $precise)) {
					return false;
				}

				continue;
			}

			if ($iterated && ($precise ? $this->referencesItems($node, $name) : $this->writesItems($node, $name))) {
				return false;
			}

			$parameter = false;
			foreach ($node->getParams() as $param) {
				$parameter = $parameter || ($param->var instanceof Variable && $param->var->name === $name);
			}

			if ($parameter) {
				if (WrittenLocals::of($node)->mayWrite($name)) {
					return false;
				}

				continue;
			}

			$written = $this->definitions($node, $name);
			if ($written === null || $written === []) {
				return false;
			}

			foreach ($written as [$value, $key]) {
				if (!$this->typable($value, $frame, $iterated || $key !== null, $depth + 1, $precise)) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * The literal names an expression may be: either arm of a ternary, a local not handed in any of what its plain
	 * writes in the body give, in whatever order they run.
	 *
	 * @return list<string>|null none for a foreach over an empty array; null where a write is anything else, the body
	 *   never writes the local, or the names are more than MAX_NAMES
	 */
	private function literalsOf(Expr $expr, Frame $frame, bool $integer = false, int $depth = 0): ?array
	{
		if ($expr instanceof String_) {
			return [$expr->value];
		}

		if ($integer && $expr instanceof Int_) {
			return [(string) $expr->value];
		}

		if ($expr instanceof StringCast || $this->isStrval($expr)) {
			$value = $expr instanceof StringCast ? $expr->expr : $expr->getArgs()[0]->value;

			return $this->literalsOf($value, $frame, true, $depth + 1);
		}

		if ($expr instanceof Concat || $expr instanceof InterpolatedString) {
			$names = [''];
			foreach ($expr instanceof Concat ? [$expr->left, $expr->right] : $expr->parts as $part) {
				$some = $part instanceof InterpolatedStringPart
					? [$part->value]
					: $this->literalsOf($part, $frame, true, $depth + 1);
				if ($some === null || count($names) * count($some) > self::MAX_NAMES) {
					return null;
				}

				$joined = [];
				foreach ($names as $one) {
					foreach ($some as $other) {
						$joined[] = $one . $other;
					}
				}

				$names = array_values(array_unique($joined));
			}

			return $names;
		}

		if ($expr instanceof ClassConstFetch) {
			$value = $this->constantValue($expr, $frame);

			return is_string($value) ? [$value] : ($integer && is_int($value) ? [(string) $value] : null);
		}

		if ($expr instanceof Ternary && $expr->if !== null) {
			$if = $this->literalsOf($expr->if, $frame, $integer, $depth + 1);
			$else = $if === null ? null : $this->literalsOf($expr->else, $frame, $integer, $depth + 1);
			$names = $if === null || $else === null ? null : array_values(array_unique([...$if, ...$else]));

			return $names === null || count($names) > self::MAX_NAMES ? null : $names;
		}

		if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			$class = strtolower($expr->class->toString());
			// A late-bound override can only narrow the one constant value declared.
			$reflection = in_array($class, ['self', 'static'], true)
				? $frame->getLexicalClass()
				: ($this->reflectionProvider->hasClass($expr->class->toString())
					? $this->reflectionProvider->getClass($expr->class->toString())
					: null);
			$variants = $reflection !== null && $reflection->hasMethod($expr->name->toString())
				? $reflection->getMethod($expr->name->toString(), new OutOfClassScope())->getVariants()
				: [];
			$strings = count($variants) === 1 ? $variants[0]->getReturnType()->getConstantStrings() : [];

			return count($strings) === 1 ? [$strings[0]->getValue()] : null;
		}

		if (
			($expr instanceof PropertyFetch
				|| $expr instanceof NullsafePropertyFetch
				|| (($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $expr->getRawArgs() === []))
			&& $expr->name instanceof Identifier
			&& $depth < ComponentTree::MAX_DEPTH
		) {
			$cases = $this->enumCasesOf($expr->var, $frame, $depth + 1);
			if ($cases === null) {
				return null;
			}

			$names = [];
			foreach ($cases as $case) {
				$value = $expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch
					? $this->enums->property($case, $expr->name->toString())
					: $this->enums->method($case, $expr->name->toString());
				$some = $value === null ? null : $this->literalsOf($value, $frame, $integer, $depth + 1);
				if ($some === null) {
					return null;
				}

				foreach ($some as $name) {
					$names[$name] = true;
				}
			}

			$names = array_keys($names);

			return count($names) > self::MAX_NAMES ? null : array_map('strval', $names);
		}

		if (
			!$expr instanceof Variable
			|| !is_string($expr->name)
			|| $expr->name === 'this'
			|| $depth >= ComponentTree::MAX_DEPTH
		) {
			return null;
		}

		$bound = $frame->boundLocal($expr->name);
		if ($bound !== null) {
			return $this->literalsOf($bound, $frame, $integer, $depth + 1);
		}

		$node = $frame->getNode();
		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $expr->name) {
				$bound = WrittenLocals::of($node)->mayWrite($expr->name) ? null : $frame->boundParameter($expr->name);

				return $bound === null ? null : $this->literalsOf($bound[0], $bound[1], $integer, $depth + 1);
			}
		}

		$written = $this->definitions($node, $expr->name);
		if ($written === null || $written === []) {
			return null;
		}

		$values = [];
		foreach ($written as [$value, $key, $path]) {
			if ($key === null) {
				$values[] = $value;

				continue;
			}

			$items = $this->itemsOf($value, $frame, $depth + 1);
			if ($items === null || count($items) > self::MAX_NAMES) {
				return null;
			}

			foreach ($items as [$itemKey, $itemValue]) {
				$element = $key ? $itemKey : self::element($itemValue, $path);
				if ($element === null) {
					return null;
				}

				$values[] = $element;
			}
		}

		$names = [];
		foreach ($values as $value) {
			$some = $this->literalsOf($value, $frame, $integer, $depth + 1);
			if ($some === null) {
				return null;
			}

			foreach ($some as $name) {
				$names[$name] = true;
			}
		}

		$names = array_keys($names);

		return count($names) > self::MAX_NAMES ? null : array_map('strval', $names);
	}

	/**
	 * The items of an array the trace knows without a scope, key and value, in order: an array literal, a class
	 * constant, or a local or a parameter bound to one whose every write is one of them and whose items nothing writes.
	 *
	 * @return list<array{Expr, Expr}>|null null for anything else
	 */
	private function itemsOf(Expr $expr, Frame $frame, int $depth): ?array
	{
		if ($expr instanceof Array_) {
			return self::literalItems($expr);
		}

		if ($expr instanceof ClassConstFetch) {
			$value = $this->constantValue($expr, $frame);

			return is_array($value) && !self::holdsObject($value)
				? self::literalItems(self::literalOfValue($value))
				: null;
		}

		if (
			$expr instanceof StaticCall
			&& $expr->class instanceof Name
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'cases'
			&& $expr->getRawArgs() === []
		) {
			$cases = $this->enums->cases($expr->class, $frame);
			if ($cases === null || count($cases) > self::MAX_NAMES) {
				return null;
			}

			$items = [];
			foreach ($cases as $position => $case) {
				$items[] = [new Int_($position), EnumCases::expressionOf($case)];
			}

			return $items;
		}

		if (
			!$expr instanceof Variable
			|| !is_string($expr->name)
			|| $expr->name === 'this'
			|| $depth >= ComponentTree::MAX_DEPTH
		) {
			return null;
		}

		$bound = $frame->boundLocal($expr->name);
		if ($bound !== null) {
			return $this->itemsOf($bound, $frame, $depth + 1);
		}

		$node = $frame->getNode();
		if ($this->writesItems($node, $expr->name)) {
			return null;
		}

		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $expr->name) {
				$bound = $param->byRef || WrittenLocals::of($node)->mayWrite($expr->name)
					? null
					: $frame->boundParameter($expr->name);

				return $bound === null ? null : $this->itemsOf($bound[0], $bound[1], $depth + 1);
			}
		}

		$written = $this->definitions($node, $expr->name);
		if ($written === null || $written === []) {
			return null;
		}

		$items = [];
		foreach ($written as [$value, $key]) {
			$some = $key === null ? $this->itemsOf($value, $frame, $depth + 1) : null;
			if ($some === null) {
				return null;
			}

			foreach ($some as $item) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * The arrays a foreach over the expression may iterate, item by item: known scope-free, else PHPStan's constant arrays.
	 *
	 * @return list<list<array{Expr, Expr|null}>>|null
	 */
	public function iteratedItems(Expr $expr, Frame $frame): ?array
	{
		$items = $this->knownItems($expr, $frame, $expr, 0);
		if ($items === null) {
			return $this->typedItems($expr, $frame);
		}

		$known = [];
		foreach ($items as [$key, $value]) {
			if (!$key instanceof Int_ && !$key instanceof String_) {
				return null;
			}

			$known[] = [$key, self::isConstantExpression($value) ? $value : null];
		}

		return [$known];
	}

	/**
	 * The enum cases an expression may be: a case named, a local or parameter bound to one, else PHPStan's cases.
	 *
	 * @return list<EnumCaseReflection>|null
	 */
	private function enumCasesOf(Expr $expr, Frame $frame, int $depth): ?array
	{
		$case = $this->enums->caseOf($expr, $frame);
		if ($case !== null) {
			return [$case];
		}

		if ($expr instanceof Variable && is_string($expr->name) && $expr->name !== 'this') {
			$bound = $frame->boundLocal($expr->name);
			if ($bound !== null) {
				return $depth >= ComponentTree::MAX_DEPTH ? null : $this->enumCasesOf($bound, $frame, $depth + 1);
			}

			$node = $frame->getNode();
			foreach ($node->getParams() as $param) {
				if ($param->var instanceof Variable && $param->var->name === $expr->name) {
					$bound = WrittenLocals::of($node)->mayWrite($expr->name)
						? null
						: $frame->boundParameter($expr->name);
					if ($bound !== null && $depth < ComponentTree::MAX_DEPTH) {
						$cases = $this->enumCasesOf($bound[0], $bound[1], $depth + 1);
						if ($cases !== null) {
							return $cases;
						}
					}
				}
			}
		}

		if (
			$this->types === null
			|| $this->boundary === null
			|| !$this->boundary->isFirstParty($frame->getStandingFile())
			|| !$this->typable($expr, $frame, false, 0)
		) {
			return null;
		}

		$read = [];
		$type = $this->types->typeOf($expr, $frame, $read);
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		$cases = [];
		foreach ($type->getEnumCases() as $caseType) {
			$cases[] = $caseType;
		}

		if (
			$cases === []
			|| count($cases) > self::MAX_NAMES
			|| !TypeCombinator::union(...$cases)->isSuperTypeOf($type)->yes()
		) {
			return null;
		}

		$reflections = [];
		foreach ($cases as $caseType) {
			$reflection = $this->enums->caseOf(
				new ClassConstFetch(new FullyQualified($caseType->getClassName()), $caseType->getEnumCaseName()),
				$frame,
			);
			if ($reflection === null) {
				return null; // @codeCoverageIgnore PHPStan builds enum case types only of declared cases
			}

			$reflections[] = $reflection;
		}

		return $reflections;
	}

	/**
	 * @param array<mixed> $value
	 */
	private static function holdsObject(array $value): bool
	{
		foreach ($value as $item) {
			if (is_object($item) || (is_array($item) && self::holdsObject($item))) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Each constant array, with every combination of optional keys, PHPStan types the iterated expression as.
	 *
	 * @return list<list<array{Expr, Expr|null}>>|null
	 */
	private function typedItems(Expr $expr, Frame $frame): ?array
	{
		if (
			$this->types === null
			|| $this->boundary === null
			|| !$this->boundary->isFirstParty($frame->getStandingFile())
			|| !$this->typable($expr, $frame, true, 0, true)
		) {
			return null;
		}

		$read = [];
		$type = $this->types->typeOf($expr, $frame, $read);
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		if (!$type->isConstantArray()->yes()) {
			return null;
		}

		$variants = [];
		foreach ($type->getConstantArrays() as $array) {
			if (count($array->getOptionalKeys()) > 3) {
				return null;
			}

			foreach ($array->getAllArrays() as $variant) {
				$keys = $variant->getKeyTypes();
				$values = $variant->getValueTypes();
				if (count($keys) > self::MAX_NAMES || count($variants) >= self::MAX_NAMES) {
					return null;
				}

				$items = [];
				foreach ($keys as $position => $key) {
					$value = $key->getValue();
					$items[] = [
						is_int($value) ? new Int_($value) : new String_($value),
						self::expressionOf($values[$position], 0),
					];
				}

				$variants[] = $items;
			}
		}

		return $variants;
	}

	/**
	 * An expression of the constant value a type holds: a scalar, null, an enum case, an array of them.
	 */
	private static function expressionOf(Type $type, int $depth): ?Expr
	{
		$scalars = $type->getConstantScalarValues();
		if (count($scalars) === 1 && $type->isConstantScalarValue()->yes()) {
			$value = $scalars[0];

			return is_string($value)
				? new String_($value)
				: (is_int($value)
					? new Int_($value)
					: (is_float($value)
						? new Float_($value)
						: new ConstFetch(new Name($value === null ? 'null' : ($value ? 'true' : 'false')))));
		}

		$cases = $type->getEnumCases();
		if (count($cases) === 1 && $type->isObject()->yes() && $cases[0]->equals($type)) {
			return new ClassConstFetch(new FullyQualified($cases[0]->getClassName()), $cases[0]->getEnumCaseName());
		}

		$arrays = $type->getConstantArrays();
		if (
			$depth >= ComponentTree::MAX_DEPTH
			|| count($arrays) !== 1
			|| !$type->isConstantArray()->yes()
			|| $arrays[0]->getOptionalKeys() !== []
		) {
			return null;
		}

		$items = [];
		$values = $arrays[0]->getValueTypes();
		foreach ($arrays[0]->getKeyTypes() as $position => $key) {
			$value = self::expressionOf($values[$position], $depth + 1);
			if ($value === null) {
				return null;
			}

			$keyValue = $key->getValue();
			$items[] = new ArrayItem($value, is_int($keyValue) ? new Int_($keyValue) : new String_($keyValue));
		}

		return new Array_($items);
	}

	/**
	 * @return list<array{Expr, Expr}>|null
	 */
	private function knownItems(Expr $expr, Frame $frame, Node $at, int $depth): ?array
	{
		if ($expr instanceof Array_) {
			return self::literalItems($expr);
		}

		if ($expr instanceof ClassConstFetch) {
			$value = $this->constantValue($expr, $frame);

			return is_array($value) && !self::holdsObject($value)
				? self::literalItems(self::literalOfValue($value))
				: null;
		}

		if (
			$expr instanceof StaticCall
			&& $expr->class instanceof Name
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'cases'
			&& $expr->getRawArgs() === []
		) {
			$cases = $this->enums->cases($expr->class, $frame);
			if ($cases === null || count($cases) > self::MAX_NAMES) {
				return null;
			}

			$items = [];
			foreach ($cases as $position => $case) {
				$items[] = [new Int_($position), EnumCases::expressionOf($case)];
			}

			return $items;
		}

		if (
			!$expr instanceof Variable
			|| !is_string($expr->name)
			|| $expr->name === 'this'
			|| $depth >= ComponentTree::MAX_DEPTH
		) {
			return null;
		}

		$bound = $frame->boundLocal($expr->name);
		if ($bound !== null) {
			return $this->knownItems($bound, $frame, $at, $depth + 1);
		}

		$node = $frame->getNode();
		if ($this->writesItems($node, $expr->name)) {
			return null;
		}

		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $expr->name) {
				$bound = $param->byRef || WrittenLocals::of($node)->mayWrite($expr->name)
					? null
					: $frame->boundParameter($expr->name);

				return $bound === null ? null : $this->knownItems($bound[0], $bound[1], $bound[0], $depth + 1);
			}
		}

		$written = $this->definitions($node, $expr->name);
		if ($written === null || count($written) !== 1 || $written[0][1] !== null) {
			return null;
		}

		$assignment = null;
		foreach ($node->getStmts() ?? [] as $stmt) {
			if ($stmt instanceof Expression && $stmt->expr instanceof Assign && $stmt->expr->expr === $written[0][0]) {
				$assignment = $stmt->expr;
			}
		}

		return $assignment !== null
			&& $assignment->getEndFilePos() < $at->getStartFilePos()
			&& BodyNodes::find(
				$node->getStmts() ?? [],
				static fn (Node $inner): bool => $inner instanceof Goto_
					|| $inner instanceof Include_
					|| $inner instanceof Eval_,
			) === []
			? $this->knownItems($written[0][0], $frame, $assignment, $depth + 1)
			: null;
	}

	/**
	 * Whether the expression evaluates the same in any body: a scalar, a constant, a named class's constant, an array.
	 */
	private static function isConstantExpression(Expr $expr): bool
	{
		if (
			$expr instanceof String_
			|| $expr instanceof Int_
			|| $expr instanceof Float_
			|| $expr instanceof ConstFetch
		) {
			return true;
		}

		if ($expr instanceof ClassConstFetch) {
			return $expr->class instanceof Name && !$expr->class->isSpecialClassName() && $expr->name instanceof Identifier;
		}

		if ($expr instanceof UnaryMinus || $expr instanceof UnaryPlus) {
			return self::isConstantExpression($expr->expr);
		}

		if ($expr instanceof Concat) {
			return self::isConstantExpression($expr->left) && self::isConstantExpression($expr->right);
		}

		if (!$expr instanceof Array_) {
			return false;
		}

		foreach ($expr->items as $item) {
			if (
				$item->byRef
				|| $item->unpack
				|| ($item->key !== null && !self::isConstantExpression($item->key))
				|| !self::isConstantExpression($item->value)
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return list<array{Expr, Expr}>|null
	 */
	private static function literalItems(Array_ $literal): ?array
	{
		$items = [];
		$positions = [];
		$next = 0;
		foreach ($literal->items as $item) {
			if ($item->unpack || $item->byRef) {
				return null;
			}

			if ($item->key === null && $next === null) {
				$items[] = [new ConstFetch(new Name('null')), $item->value];

				continue;
			}

			if ($item->key === null) {
				$key = new Int_($next);
				$next++;
			} elseif ($item->key instanceof Int_) {
				$key = $item->key;
			} elseif ($item->key instanceof String_) {
				$key = (string) (int) $item->key->value === $item->key->value
					? new Int_((int) $item->key->value)
					: $item->key;
			} else {
				// A key the literal computes: what follows numbers on from a key it does not know.
				$items[] = [$item->key, $item->value];
				$next = null;

				continue;
			}

			if ($key instanceof Int_ && $next !== null && $key->value >= $next) {
				$next = $key->value + 1;
			}

			// A key written again keeps its place and takes the later value.
			$at = ($key instanceof Int_ ? 'i' : 's') . $key->value;
			if (isset($positions[$at])) {
				$items[$positions[$at]] = [$items[$positions[$at]][0], $item->value];
			} else {
				$positions[$at] = count($items);
				$items[] = [$key, $item->value];
			}
		}

		return $items;
	}

	/**
	 * An array literal holding a constant's value: a string, an integer and an array of them as written, anything else
	 * a value no name is read from.
	 *
	 * @param array<mixed> $value
	 */
	private static function literalOfValue(array $value): Array_
	{
		$items = [];
		foreach ($value as $key => $item) {
			$items[] = new ArrayItem(
				is_string($item)
					? new String_($item)
					: (is_int($item)
						? new Int_($item)
						: (is_array($item) ? self::literalOfValue($item) : new ConstFetch(new Name('null')))),
				is_string($key) ? new String_($key) : new Int_($key),
			);
		}

		return new Array_($items);
	}

	/**
	 * What a destructuring takes from an item at the path of keys leading to the variable; null where the item is no
	 * array literal holding it.
	 *
	 * @param list<int|string> $path
	 */
	private static function element(Expr $value, array $path): ?Expr
	{
		foreach ($path as $step) {
			$items = $value instanceof Array_ ? self::literalItems($value) : null;
			if ($items === null) {
				return null;
			}

			$found = null;
			foreach ($items as [$key, $item]) {
				if (($key instanceof String_ || $key instanceof Int_) && $key->value === $step) {
					$found = $item;
				}
			}

			if ($found === null) {
				return null;
			}

			$value = $found;
		}

		return $value;
	}

	/**
	 * The keys a destructuring takes the variable at, outermost first (`[$a, [, $b]]` takes $b at 1, 1).
	 *
	 * @param List_|Array_ $target
	 * @return list<int|string>|null null where it is not taken once under literal keys
	 */
	private static function destructuredAt(Expr $target, string $name): ?array
	{
		$found = null;
		$position = 0;
		foreach ($target->items as $item) {
			if ($item === null) {
				$position++;

				continue;
			}

			if ($item->key === null) {
				$key = $position;
				$position++;
			} elseif ($item->key instanceof String_ || $item->key instanceof Int_) {
				$key = $item->key->value;
			} else {
				return null;
			}

			$inner = $item->value;
			if ($item->byRef || !self::names($inner, $name)) {
				if ($item->byRef && self::names($inner, $name)) {
					return null;
				}

				continue;
			}

			if ($found !== null) {
				return null;
			}

			if ($inner instanceof Variable) {
				$found = [$key];
			} elseif ($inner instanceof List_ || $inner instanceof Array_) {
				$below = self::destructuredAt($inner, $name);
				if ($below === null) {
					return null;
				}

				$found = [$key, ...$below];
			} else {
				return null;
			}
		}

		return $found;
	}

	/**
	 * Whether the body may change an item of the local's array without assigning the local: written, appended, unset,
	 * taken or iterated by reference, or handed to a call that may take it by reference.
	 */
	private function writesItems(FunctionLike $node, string $name): bool
	{
		$key = spl_object_id($node) . "\0items\0" . $name;
		$known = $this->itemWrites[$key] ?? null;
		if ($known !== null && $known[0] === $node) {
			return $known[1];
		}

		$writes = BodyNodes::find(
			$node->getStmts() ?? [],
			function (Node $inner) use ($name): bool {
				if ($inner instanceof Assign || $inner instanceof AssignOp) {
					return self::writesElement($inner->var, $name);
				}

				if ($inner instanceof AssignRef) {
					return self::writesElement($inner->var, $name) || self::rootedAt($inner->expr, $name);
				}

				if (
					$inner instanceof PreInc
					|| $inner instanceof PostInc
					|| $inner instanceof PreDec
					|| $inner instanceof PostDec
				) {
					return self::rootedAt($inner->var, $name);
				}

				if ($inner instanceof Unset_) {
					foreach ($inner->vars as $var) {
						if (self::writesElement($var, $name)) {
							return true;
						}
					}

					return false;
				}

				if ($inner instanceof Foreach_) {
					return ($inner->byRef && self::rootedAt($inner->expr, $name))
						|| self::writesElement($inner->valueVar, $name)
						|| ($inner->keyVar !== null && self::writesElement($inner->keyVar, $name));
				}

				if ($inner instanceof FuncCall) {
					foreach ($inner->getRawArgs() as $arg) {
						if (
							$arg instanceof Arg
							&& $arg->value instanceof ArrayDimFetch
							&& self::rootedAt($arg->value, $name)
						) {
							return true;
						}
					}

					return !$this->keepsArguments($inner, $name);
				}

				if (
					$inner instanceof MethodCall
					|| $inner instanceof NullsafeMethodCall
					|| $inner instanceof StaticCall
					|| $inner instanceof New_
				) {
					foreach ($inner->getRawArgs() as $arg) {
						if ($arg instanceof Arg && self::rootedAt($arg->value, $name)) {
							return true;
						}
					}
				}

				return false;
			},
			true,
		) !== [];
		$this->itemWrites[$key] = [$node, $writes];

		return $writes;
	}

	/**
	 * Whether the body may take an item of the local's array by reference or hand it to a call.
	 */
	private function referencesItems(FunctionLike $node, string $name): bool
	{
		$key = spl_object_id($node) . "\0references\0" . $name;
		$known = $this->itemWrites[$key] ?? null;
		if ($known !== null && $known[0] === $node) {
			return $known[1];
		}

		$references = BodyNodes::find(
			$node->getStmts() ?? [],
			function (Node $inner) use ($name): bool {
				if ($inner instanceof Assign && ($inner->var instanceof List_ || $inner->var instanceof Array_)) {
					return self::writesElement($inner->var, $name);
				}

				if ($inner instanceof AssignRef) {
					return self::writesElement($inner->var, $name) || self::rootedAt($inner->expr, $name);
				}

				if ($inner instanceof Foreach_) {
					return ($inner->byRef && self::rootedAt($inner->expr, $name))
						|| self::writesElement($inner->valueVar, $name)
						|| ($inner->keyVar !== null && self::writesElement($inner->keyVar, $name));
				}

				if ($inner instanceof FuncCall) {
					foreach ($inner->getRawArgs() as $arg) {
						if (
							$arg instanceof Arg
							&& $arg->value instanceof ArrayDimFetch
							&& self::rootedAt($arg->value, $name)
						) {
							return true;
						}
					}

					return !$this->keepsArguments($inner, $name);
				}

				if (
					$inner instanceof MethodCall
					|| $inner instanceof NullsafeMethodCall
					|| $inner instanceof StaticCall
					|| $inner instanceof New_
				) {
					foreach ($inner->getRawArgs() as $arg) {
						if ($arg instanceof Arg && self::rootedAt($arg->value, $name)) {
							return true;
						}
					}
				}

				return false;
			},
			true,
		) !== [];
		$this->itemWrites[$key] = [$node, $references];

		return $references;
	}

	/**
	 * A write target reaching into the local's array: an element of it, or a destructuring writing one.
	 */
	private static function writesElement(Expr $target, string $name): bool
	{
		if ($target instanceof ArrayDimFetch) {
			return self::rootedAt($target, $name);
		}

		if ($target instanceof List_ || $target instanceof Array_) {
			foreach ($target->items as $item) {
				if ($item !== null && self::writesElement($item->value, $name)) {
					return true;
				}
			}
		}

		return false;
	}

	private static function rootedAt(Expr $expr, string $name): bool
	{
		while ($expr instanceof ArrayDimFetch) {
			$expr = $expr->var;
		}

		return $expr instanceof Variable && $expr->name === $name;
	}

	/**
	 * @return mixed
	 */
	private function constantValue(ClassConstFetch $expr, Frame $frame)
	{
		if (!$expr->class instanceof Name || !$expr->name instanceof Identifier) {
			return null;
		}

		$class = strtolower($expr->class->toString());
		$reflection = $class === 'self'
			? $frame->getLexicalClass()
			: ($class === 'static'
				? HierarchyOverrides::lateStatic($this->overrides, $frame, $expr->name->toString())
				: ($class === 'parent'
					? $frame->getLexicalClass()->getParentClass()
					: ($this->reflectionProvider->hasClass($expr->class->toString())
						? $this->reflectionProvider->getClass($expr->class->toString())
						: null)));
		$native = $reflection === null ? null : $reflection->getNativeReflection();
		if ($native === null || !$native->hasConstant($expr->name->toString())) {
			return null;
		}

		try {
			return $native->getConstant($expr->name->toString());
		} catch (IdentifierNotFound | UnableToCompileNode $e) {
			return null; // The value names a class or a constant that does not exist.
		}
	}

	/**
	 * The values a body's writes give a local, a closure, an arrow function or a class declared in it apart (a closure
	 * using it by reference is a write).
	 *
	 * @return list<array{Expr, bool|null, list<int|string>}>|null null where a write gives no plain value
	 */
	private function definitions(FunctionLike $node, string $name): ?array
	{
		$key = spl_object_id($node) . "\0" . $name;
		$known = $this->definitions[$key] ?? null;
		if ($known !== null && $known[0] === $node) {
			return $known[1];
		}

		$stmts = $node->getStmts() ?? [];
		$values = [];
		$plain = true;
		foreach (BodyNodes::find($stmts, static fn (Node $inner): bool => $inner instanceof Closure) as $closure) {
			foreach ($closure instanceof Closure ? $closure->uses : [] as $use) {
				$plain = $plain && !($use->byRef && $use->var->name === $name);
			}
		}

		foreach ($plain ? BodyNodes::find($stmts, static fn (Node $inner): bool => true, true) : [] as $inner) {
			if (!$this->defines($inner, $name, $values)) {
				$plain = false;

				break;
			}
		}

		$this->definitions[$key] = [$node, $plain ? $values : null];

		return $plain ? $values : null;
	}

	/**
	 * Whether a node of the body leaves the local a plain value, the values it assigns added: an assigned value, or the
	 * key (true) or the value at the destructuring's path (false) of each item a foreach iterates.
	 *
	 * @param list<array{Expr, bool|null, list<int|string>}> $values
	 */
	private function defines(Node $inner, string $name, array &$values): bool
	{
		if ($inner instanceof Variable) {
			return is_string($inner->name);
		}

		if ($inner instanceof Assign && $inner->var instanceof Variable && $inner->var->name === $name) {
			$values[] = [$inner->expr, null, []];

			return true;
		}

		if ($inner instanceof Assign || $inner instanceof AssignOp) {
			return !self::names($inner->var, $name);
		}

		if ($inner instanceof AssignRef) {
			return !self::names($inner->var, $name) && !self::names($inner->expr, $name);
		}

		if ($inner instanceof Foreach_) {
			$key = $inner->keyVar !== null && self::names($inner->keyVar, $name);
			$value = self::names($inner->valueVar, $name);
			if (!$key && !$value) {
				return true;
			}

			if ($inner->byRef || ($key && ($value || !$inner->keyVar instanceof Variable))) {
				return false;
			}

			$path = $key || $inner->valueVar instanceof Variable
				? []
				: ($inner->valueVar instanceof List_ || $inner->valueVar instanceof Array_
					? self::destructuredAt($inner->valueVar, $name)
					: null);
			if ($path === null) {
				return false;
			}

			$values[] = [$inner->expr, $key, $path];

			return true;
		}

		if ($inner instanceof Unset_ || $inner instanceof Global_) {
			foreach ($inner->vars as $var) {
				if (self::names($var, $name)) {
					return false;
				}
			}

			return true;
		}

		if ($inner instanceof StaticVar || $inner instanceof Catch_) {
			return $inner->var === null || $inner->var->name !== $name;
		}

		return !$inner instanceof FuncCall || $this->keepsArguments($inner, $name);
	}

	/**
	 * Whether a function call leaves the local as it was: it is no argument the function takes by reference, and the
	 * function writes no local of the caller (`extract()`, `parse_str()`).
	 */
	private function keepsArguments(FuncCall $call, string $name): bool
	{
		if (!$call->name instanceof Name) {
			foreach ($call->getRawArgs() as $arg) {
				if ($arg instanceof Arg && self::names($arg->value, $name)) {
					return false;
				}
			}

			return true;
		}

		if (in_array(strtolower($call->name->toString()), ['extract', 'parse_str'], true)) {
			return false;
		}

		$parameters = null;
		foreach ($call->getRawArgs() as $position => $arg) {
			if (!$arg instanceof Arg || !self::names($arg->value, $name)) {
				continue;
			}

			if ($parameters === null) {
				if (!$this->reflectionProvider->hasFunction($call->name, null)) {
					return false;
				}

				$parameters = $this->reflectionProvider->getFunction(
					$call->name,
					null,
				)->getVariants()[0]->getParameters();
			}

			$parameter = $arg->name === null ? ($parameters[$position] ?? null) : null;
			$argName = $arg->name === null ? null : $arg->name->toString();
			foreach ($parameters as $named) {
				if ($named->getName() === $argName) {
					$parameter = $named;
				}
			}

			$last = $parameters === [] ? null : $parameters[count($parameters) - 1];
			$parameter ??= $last !== null && $last->isVariadic() ? $last : null;
			if ($parameter === null || !$parameter->passedByReference()->no()) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a parameter the body leaves unchanged is bound to null, through the bodies entered, as far as the bound
	 * expression tells: true for `null`, false for a scalar, an array or a `new`, null for anything else.
	 */
	public function boundToNull(Variable $variable, Frame $frame, int $depth = 0): ?bool
	{
		if (!is_string($variable->name) || $depth >= ComponentTree::MAX_DEPTH) {
			return null;
		}

		$bound = $frame->boundParameter($variable->name);
		if ($bound === null) {
			return null;
		}

		[$expr, $in] = $bound;
		$null = null;
		if ($expr instanceof ConstFetch) {
			$name = strtolower($expr->name->toString());
			$null = $name === 'null' ? true : (in_array($name, ['true', 'false'], true) ? false : null);
		} elseif (
			$expr instanceof String_
			|| $expr instanceof Int_
			|| $expr instanceof Array_
			|| $expr instanceof New_
		) {
			$null = false;
		} elseif ($expr instanceof Variable) {
			$null = $this->boundToNull($expr, $in, $depth + 1);
		}

		return $null === null || WrittenLocals::of($frame->getNode())->mayWrite($variable->name) ? null : $null;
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

	/**
	 * @phpstan-assert-if-true FuncCall $expr
	 */
	private function isStrval(Expr $expr): bool
	{
		return $expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& !$expr->isPartialFunctionApplication()
			&& count($expr->getArgs()) === 1
			&& !$expr->getArgs()[0]->unpack
			&& $this->reflectionProvider->hasFunction($expr->name, null)
			&& $this->reflectionProvider->getFunction($expr->name, null)->getName() === 'strval';
	}

	/**
	 * The ArrayAccess methods cast an integer name to a string; the container's own methods take a string.
	 */
	private static function takesInteger(ReflectionMethod $target): bool
	{
		return strncmp(strtolower($target->getName()), 'offset', 6) === 0;
	}

	private static function isFalse(?Arg $arg): bool
	{
		return $arg !== null && $arg->value instanceof ConstFetch && strtolower(
			$arg->value->name->toString(),
		) === 'false';
	}

}
