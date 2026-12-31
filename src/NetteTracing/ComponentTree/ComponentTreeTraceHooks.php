<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Trace\Compose\ConditionOutcomes;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Dispatch\DeclarationMemo;
use OriPhpstan\Trace\Dispatch\DeclaredClasses;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use function array_key_exists;
use function assert;
use function count;
use function in_array;
use function spl_object_id;
use function strtolower;

/**
 * The component tree as a domain of its own, whose state is the tree: a call that may create a container is followed
 * into its body, or creates an open container of the class it declares where its body is not entered.
 */
final class ComponentTreeTraceHooks implements TraceHooks, ConditionOutcomes
{

	private NetteModel $nette;

	private ?VendorBoundary $boundary;

	private ComponentTreeModel $tree;

	private ReflectionProvider $reflectionProvider;

	private DeclaredClasses $declared;

	private DeclaredClasses $declaredInMethods;

	/** @var list<ContainerFactories> */
	private array $factories;

	/** @var array<int, New_> */
	private array $constructions = [];

	/** @var array<string, string|null> */
	private array $generated = [];

	/** @var array<string, true> */
	private array $keptProperties = [];

	private ?HierarchyOverrides $overrides;

	private ?ComponentAdds $adds;

	/** @var array<string, true> the bodies whose next call hands a value to their own template */
	private array $handing = [];

	/**
	 * @param list<ContainerFactories> $factories
	 * @param DeclarationMemo|null $memo the classes declared in methods, for every trace given it; with $types nothing else is shared
	 * @param ComponentAdds|null $adds where the trace keeps the adds it runs, null for a trace nobody asks for them
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		NetteModel $nette,
		array $factories = [],
		?ComponentTreeModel $tree = null,
		?DeclarationMemo $memo = null,
		?ExpressionTypes $types = null,
		?VendorBoundary $boundary = null,
		?HierarchyOverrides $overrides = null,
		?MethodSummaries $summaries = null,
		?ComponentAdds $adds = null
	)
	{
		$this->adds = $adds;
		$this->overrides = $overrides;
		$this->nette = $nette;
		$this->reflectionProvider = $reflectionProvider;
		$this->tree = $tree ?? new ComponentTreeModel(
			$reflectionProvider,
			$overrides,
			false,
			$types,
			$boundary,
			$summaries,
			$adds,
		);
		$this->declared = new DeclaredClasses($reflectionProvider, $types === null ? $memo : null, $types, $boundary);
		$this->declaredInMethods = $types === null || $memo === null
			? $this->declared
			: new DeclaredClasses($reflectionProvider, $memo);
		$this->boundary = $boundary;
		$this->factories = $factories;
	}

	/**
	 * A property of the traced object whose form is asked: a container assigned to it stays in sight.
	 */
	public function keepProperty(string $name): void
	{
		$this->keptProperties[$name] = true;
	}

	/**
	 * A container stored where the trace does not keep it is out of sight from there on.
	 */
	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		$state = NetteModel::afterStatement($stmt, TemplateObject::held($state));

		return $this->tree->stored($stmt, $frame, $state, $this, $this->keptProperties);
	}

	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return false;
	}

	/**
	 * The component model's ArrayAccess trait is modelled in every class using it, nette/forms' containers included,
	 * and nette/forms on an object of a class overriding none of its methods.
	 */
	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->models($target)
			|| TemplateObject::models($target)
			|| ComponentTree::operation($target) !== null
			|| (FormFactories::claims($target) && !$this->overridesPackage($receiver, $frame))
			|| $this->generated($target, $frame) !== null
			|| $this->factoryOf($receiver, $target->getName(), $target) !== null;
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		if ($this->generated($target, $frame) !== null) {
			return null;
		}

		if (TemplateObject::models($target)) {
			unset($this->handing[$frame->activation()]);

			return TemplateObject::call($target->getName(), $call, $frame, $state, $this);
		}

		$ancestor = $this->boundary !== null && $this->boundary->isFirstParty($frame->getStandingFile())
			? $this->tree->ancestorCall($target, $call, $frame, $state, $this)
			: null;
		if ($ancestor !== null) {
			return [Flow::NEXT, $ancestor];
		}

		if (
			ComponentTree::operation($target) === null
			&& !FormFactories::addsComponent($target)
			&& !FormFactories::claims($target)
		) {
			$factory = $this->reflectionProvider->hasClass($target->getDeclaringClass()->getName())
				? $this->factoryOf(
					$this->reflectionProvider->getClass($target->getDeclaringClass()->getName()),
					$target->getName(),
					$target,
				)
				: null;

			return $factory === null
				? $this->nette->boundaryCall($target, $call, $state)
				: $this->tree->factoryCall($factory, $call, $frame, $state, $this);
		}

		return $this->tree->boundaryCall($target, $call, $frame, $state, $this);
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		if (!$call->name instanceof Identifier) {
			return null;
		}

		if (TemplateObject::writes($call, $frame, $state, $this)) {
			unset($this->handing[$frame->activation()]);

			return TemplateObject::call($call->name->toString(), $call, $frame, $state, $this);
		}

		$factory = $this->factoryOf($receiver, $call->name->toString(), null);

		return $factory === null ? null : $this->tree->factoryCall($factory, $call, $frame, $state, $this);
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$generated = $this->generated($target, $frame);
		if ($generated !== null) {
			return [[$this->construction($generated, $call), '', [], true]];
		}

		return $this->tree->callsBack($target, $call, $frame, $state, $this);
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		$template = TemplateObject::isNamed($expr)
			? TemplateObject::read(
				$expr,
				$frame,
				$state,
				$this,
				fn (Expr $receiver): ?ClassReflection => $this->receiverClass($receiver, $frame),
			)
			: [];

		return $template !== []
			? $template
			: $this->tree->childValue($expr, $frame, $state, $this) ?? $this->madeValue($expr, $frame, $state);
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		return $this->tree->iteratedChildren($expr, $frame, $state, $this);
	}

	public function iteratedItems(Expr $expr, Frame $frame): ?array
	{
		return $this->tree->iteratedItems($expr, $frame);
	}

	/**
	 * @return array<string, true>
	 */
	private function madeValue(Expr $expr, Frame $frame, PathState $state): array
	{
		if (!$expr instanceof CallLike) {
			return [];
		}

		// A body returning only an object the trace does not know created a container of the declared class.
		$result = $state->local($frame->activation(), ValueId::result($expr));
		if ($result !== [] && $result !== [ValueId::UNKNOWN => true]) {
			return [];
		}

		$made = $this->madeId($expr, $frame);

		return $made !== null && ComponentTreeModel::tree($state)->tracks($made) ? [$made => true] : [];
	}

	public function holdsFields(string $id): bool
	{
		return ComponentTreeModel::holdsFields($id);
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
		return isset($this->handing[$frame->activation()]) ? $state : ComponentTreeModel::opened($ids, $state);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return ComponentTreeModel::opened($ids, $state);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		if (
			$call->getReason() === OpaqueCall::OVERRIDABLE
			&& $this->overrides !== null
			&& $this->overrides->strict()
		) {
			return $state;
		}

		$ids = [];
		foreach ($call->getHanded() as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		return ComponentTreeModel::opened($ids, $state);
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		return $this->declaredClass($receiver, $frame);
	}

	private function declaredClass(Expr $expr, Frame $frame, int $depth = 0): ?ClassReflection
	{
		return ($frame->isFree() ? $this->declared : $this->declaredInMethods)->classOf($expr, $frame, $depth);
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

	/**
	 * A parameter compared with null is decided where the bodies entered bind it to a literal (`new Form()` leaving the
	 * name null).
	 */
	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		$decided = $this->nette->condition($condition, $state);
		if ($decided !== null || !($condition instanceof Identical || $condition instanceof NotIdentical)) {
			return $decided;
		}

		$called = self::isNull($condition->right) ? $condition->left : $condition->right;
		if (
			($called instanceof MethodCall || $called instanceof NullsafeMethodCall)
			&& (self::isNull($condition->left) || self::isNull($condition->right))
		) {
			$null = $this->returnsNull($called, $frame, $state);

			return $null === null ? null : ($condition instanceof Identical ? $null : !$null);
		}

		$variable = $condition->left instanceof Variable ? $condition->left : $condition->right;
		$other = $variable === $condition->left ? $condition->right : $condition->left;
		if (
			!$variable instanceof Variable
			|| !$other instanceof ConstFetch
			|| strtolower($other->name->toString()) !== 'null'
		) {
			return null;
		}

		$null = $this->tree->boundToNull($variable, $frame);

		return $null === null ? null : ($condition instanceof Identical ? $null : !$null);
	}

	/**
	 * A check of a child by a literal name holds it present or absent in the code entered on its outcome.
	 */
	public function assume(Expr $condition, bool $outcome, Frame $frame, PathState $state): ?PathState
	{
		return $this->tree->assumed($condition, $outcome, $frame, $state, $this);
	}

	private static function isNull(Expr $expr): bool
	{
		return $expr instanceof ConstFetch && strtolower($expr->name->toString()) === 'null';
	}

	/**
	 * False when a call on objects the trace knows cannot have returned null: every receiver's resolved method declares a
	 * return type without null, or it is getComponent($name, false) of a name every receiver certainly holds.
	 *
	 * @param MethodCall|NullsafeMethodCall $call
	 * @return bool|null null when the path does not decide it
	 */
	private function returnsNull($call, Frame $frame, PathState $state): ?bool
	{
		if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
			return null;
		}

		$receivers = Values::of($call->var, $frame, $state, $this);
		if ($receivers === [] || isset($receivers[ValueId::UNKNOWN])) {
			return null;
		}

		$method = $call->name->toString();
		$tree = ComponentTreeModel::tree($state);
		$args = $call->getArgs();
		$name = $args[0]->value ?? null;
		$throw = $args[1]->value ?? null;
		$lookup = strtolower($method) === 'getcomponent'
			&& $name instanceof String_
			&& $throw instanceof ConstFetch
			&& strtolower($throw->name->toString()) === 'false';
		$presences = [];
		foreach ($receivers as $id => $_) {
			$class = $id === ValueId::ENTRY
				? $frame->getEntryClass()
				: (ValueId::isAllocation($id) && $this->reflectionProvider->hasClass(ValueId::allocatedClass($id))
					? $this->reflectionProvider->getClass(ValueId::allocatedClass($id))
					: null);
			if ($class === null || !$class->hasNativeMethod($method)) {
				return null;
			}

			if ($lookup && $class->is(IContainer::class)) {
				$presences[$tree->presence($id, $name->value)] = true;

				continue;
			}

			$type = $class->getNativeReflection()->getMethod($method)->getReturnType();
			if ($type === null || $type->allowsNull()) {
				return null;
			}

			$presences[Certainty::HAPPENS] = true;
		}

		return $presences === [Certainty::HAPPENS => true] ? false : null;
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
			$this->tree->getMultipliers()->created($call, $id, $frame);
			if ($this->adds !== null) {
				$this->adds->created($id, $frame);
			}

			return ComponentTreeModel::allocated($class, $id, $state);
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
		if ($this->handing !== []) {
			unset($this->handing[$frame->activation()]);
		}

		if (TemplateObject::writes($call, $frame, $state, $this)) {
			$this->handing[$frame->activation()] = true;
		}

		$made = $this->madeId($call, $frame);
		if ($made === null) {
			return $state;
		}

		$domain = $state->getDomain();
		assert($domain instanceof ComponentTreeHolder);

		return $state->withDomain(
			$domain->withComponentTree(
				$domain->getComponentTree()->withParent($made, ComponentTreeState::UNREAD_CREATOR),
			),
		);
	}

	/**
	 * Whether every object held is a multiplier that creates the child of any name it is asked for.
	 *
	 * @param array<string, true> $ids
	 */
	public function createEveryChild(array $ids): bool
	{
		return $this->tree->getMultipliers()->createEveryChild($ids) === true;
	}

	/**
	 * The classes the factory of the multiplier declares it returns.
	 *
	 * @return list<string>
	 */
	public function classesOfMultiplier(string $id): array
	{
		return $this->tree->getMultipliers()->classesIn($id);
	}

	/**
	 * The files declaring the properties and methods whose declared types named a class, and those of the classes
	 * named: the answer depends on them as on the bodies the trace read.
	 *
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return [
			...$this->declared->getReadFiles(),
			...($this->declaredInMethods === $this->declared ? [] : $this->declaredInMethods->getReadFiles()),
			...$this->tree->getReadFiles(),
		];
	}

	/**
	 * A call that may return a container whose body is not entered, or a followed one: an allocation for the core,
	 * positioned at the method name, so no `new` shares it.
	 */
	private function madeId(CallLike $call, Frame $frame): ?string
	{
		if (
			!($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall)
			|| !$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
			|| in_array(strtolower($call->name->toString()), ['getcomponent', 'offsetget'], true)
			|| ($call instanceof StaticCall && (
				!$call->class instanceof Name
				|| in_array(strtolower($call->class->toString()), ['self', 'static', 'parent'], true)
			))
		) {
			return null;
		}

		$class = $this->declared->rememberedName(
			'made',
			$call,
			$frame,
			fn (): ?string => $this->madeClass($call, $frame),
		);

		return $class === null
			? null
			: ValueId::allocation($class, $frame->getFile(), $call->name->getStartFilePos(), false, $frame);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function madeClass(CallLike $call, Frame $frame): ?string
	{
		assert($call->name instanceof Identifier);
		$class = $this->declaredClass($call, $frame);
		if (
			$class === null
			|| !$class->is(IContainer::class)
			|| (!$call instanceof StaticCall && $this->createsModelled($call->var, $call->name->toString(), $frame))
		) {
			return null;
		}

		return $class->getName();
	}

	/**
	 * A factory of nette/forms the model answers creates the container itself, as does one an area declares.
	 */
	private function createsModelled(Expr $receiver, string $name, Frame $frame): bool
	{
		$owner = $this->declaredClass($receiver, $frame, 1);
		if ($owner === null) {
			return false; // @codeCoverageIgnore asked only after the call's receiver class resolved
		}

		if (!$owner->getNativeReflection()->hasMethod($name)) {
			return $this->factoryOf($owner, $name, null) !== null;
		}

		$method = $owner->getNativeReflection()->getMethod($name);
		if ($this->factoryOf($owner, $name, $method) !== null) {
			return true;
		}

		return FormFactories::factory($method) !== null && !$this->overridesPackage($owner, $frame);
	}

	/**
	 * The class overrides a method of nette/forms its bodies call on themselves, or a subclass may.
	 */
	private function overridesPackage(ClassReflection $class, Frame $frame): bool
	{
		$class = $this->overrides === null ? $class : $this->overrides->canonical($class);

		return FormFactories::overridesPackage($class->getNativeReflection())
			|| ($this->overrides !== null && $this->overrides->mayOverridePackage($class, $frame));
	}

	/**
	 * The class a generated factory's method constructs: an interface's only method `create()`, declaring one class
	 * that can be instantiated, which no code of the scanned set implements.
	 */
	private function generated(ReflectionMethod $target, Frame $frame): ?string
	{
		$key = $target->getDeclaringClass()->getName() . '::' . $target->getName();
		if (!array_key_exists($key, $this->generated)) {
			$this->generated[$key] = $this->generatedClass($target);
		}

		$class = $this->generated[$key];

		return $class !== null
			&& $this->overrides !== null
			&& $this->overrides->implemented(
				$this->reflectionProvider->getClass($target->getDeclaringClass()->getName()),
				$target->getName(),
				$frame,
			)
			? null
			: $class;
	}

	private function generatedClass(ReflectionMethod $target): ?string
	{
		$interface = $target->getDeclaringClass();
		if (
			!$interface->isInterface()
			|| strtolower($target->getName()) !== 'create'
			|| count($interface->getMethods()) !== 1
			|| !$this->reflectionProvider->hasClass($interface->getName())
		) {
			return null;
		}

		$declared = $this->reflectionProvider->getClass($interface->getName());
		if (!$declared->hasNativeMethod($target->getName())) {
			return null; // @codeCoverageIgnore the target is a native method of the interface
		}

		$classes = TypeCombinator::removeNull(
			$declared->getNativeMethod($target->getName())->getVariants()[0]->getReturnType(),
		)->getObjectClassReflections();
		if (count($classes) !== 1 || !$classes[0]->isClass() || $classes[0]->isAbstract()) {
			return null;
		}

		return $classes[0]->is(IContainer::class) ? $classes[0]->getName() : null;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function construction(string $class, $call): New_
	{
		return $this->constructions[spl_object_id($call)] ??= new New_(
			new FullyQualified($class),
			[],
			$call->getAttributes(),
		);
	}

	private function factoryOf(
		ClassReflection $receiver,
		string $methodName,
		?ReflectionMethod $target
	): ?ContainerFactory
	{
		foreach ($this->factories as $factories) {
			$factory = $factories->factoryOf($receiver, $methodName, $target);
			if ($factory !== null) {
				return $factory;
			}
		}

		return null;
	}

	public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->overrides !== null && $this->overrides->mayOverride($target, $receiver, $frame);
	}

	/**
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

}
