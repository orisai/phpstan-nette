<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\TraceHooks;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Compose\Values;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use function count;
use function in_array;
use function strtolower;

// The component tree as a domain of its own (ComponentTreeModel), whose state is the tree: a call that may create a
// container is followed into its body, and one whose body is not entered creates an open container of the class it
// declares.
final class ComponentTreeTraceHooks implements TraceHooks
{

	private NetteModel $nette;

	private ComponentTreeModel $tree;

	/** @var array<string, true> */
	private array $readFiles = [];

	public function __construct(ReflectionProvider $reflectionProvider, NetteModel $nette)
	{
		$this->nette = $nette;
		$this->tree = new ComponentTreeModel($reflectionProvider);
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
		if (
			ComponentTree::operation($target) === null
			&& !FormFactories::addsComponent($target)
			&& !FormFactories::claims($target)
		) {
			return $this->nette->boundaryCall($target, $call, $state);
		}

		return $this->tree->boundaryCall($target, $call, $frame, $state, $this);
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		return null;
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		return $this->tree->callsBack($target, $call, $frame, $state, $this);
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		return $this->tree->childValue($expr, $frame, $state, $this) ?? $this->madeValue($expr, $frame, $state);
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		return $this->tree->iteratedChildren($expr, $frame, $state, $this);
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
		return ComponentTreeModel::opened($ids, $state);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return ComponentTreeModel::opened($ids, $state);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		$ids = [];
		foreach ($call->getHanded() as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		return ComponentTreeModel::opened($ids, $state);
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
		$made = $this->madeId($call, $frame);
		if ($made === null) {
			return $state;
		}

		return $state->withDomain(
			ComponentTreeModel::tree($state)->withParent($made, ComponentTreeState::UNREAD_CREATOR),
		);
	}

	// The container a method call may return when its body is not entered: one of the class the call declares, opened.
	// The files declaring the properties and methods whose declared types named a class, and those of the classes named:
	// the answer depends on them as on the bodies the trace read.

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		$files = [];
		foreach ($this->readFiles as $file => $_) {
			$files[] = $file;
		}

		return $files;
	}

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

			$property = $owner->getInstanceProperty($name, new OutOfClassScope());
			$this->read($property->getDeclaringClass());

			return $this->named(self::singleClass($property->getReadableType()));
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

			$method = $owner->getMethod($name, new OutOfClassScope());
			$this->read($method->getDeclaringClass());
			$returned = TypeCombinator::removeNull($method->getVariants()[0]->getReturnType());

			return $returned instanceof StaticType ? $owner : $this->named(self::singleClass($returned));
		}

		return null;
	}

	private function named(?ClassReflection $class): ?ClassReflection
	{
		foreach ($class === null ? [] : $class->getAncestors() as $ancestor) {
			$this->read($ancestor);
		}

		return $class;
	}

	private function read(ClassReflection $class): void
	{
		$file = $class->getFileName();
		if ($file !== null) {
			$this->readFiles[$file] = true;
		}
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

}
