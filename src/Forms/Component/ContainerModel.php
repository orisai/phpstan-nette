<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Application\UI\Component as UiComponent;
use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form as NetteForm;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\WizardMeta;
use OriPhpstan\Nette\Forms\Graph\ClosureScope;
use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use OriPhpstan\Nette\Forms\Inference\BodyReads;
use OriPhpstan\Nette\Forms\Inference\EventContextLocator;
use OriPhpstan\Nette\Forms\Inference\EventPropertyName;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use OriPhpstan\Nette\Forms\Type\ReplicatorObjectType;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\OutsideStratum;
use OriPhpstan\Nette\Support\PassedArguments;
use OriPhpstan\Nette\Support\ReflectedClasses;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_slice;
use function array_unshift;
use function array_values;
use function count;
use function explode;
use function in_array;
use function is_string;
use function lcfirst;
use function ltrim;
use function sha1;
use function spl_object_id;
use function strcasecmp;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

final class ContainerModel
{

	private const REPLICATOR_OFFSET_SENTINEL = "\x00offset";

	private const WIZARD_MAX_STEPS = 100;

	private static ?bool $addSubmitTakesAHandler = null;

	private FormShapeCache $cache;

	private Parser $parser;

	private ControlAnnotationValueTypeReader $catalogReader;

	/** @var array<string, list<Class_>> */
	private array $fileClassesCache = [];

	/** @var array<int, array{m: ClassMethod, nodes: array<class-string<Node>, array<Node>>}> */
	private array $methodBodyNodeCache = [];

	/** @var array<string, array{0: Class_, 1: ClassMethod}|null> */
	private array $ownerAndEnclosingCache = [];

	private FormShapes $shapes;

	private OpenQuestions $questions;

	private ?string $currentFile = null;

	private PassedArguments $passedArguments;

	private Subtypes $containers;

	private OpenResolutions $resolutions;

	public function __construct(
		Parser $parser,
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		FormShapes $shapes,
		OpenQuestions $questions,
		ReflectionProvider $reflectionProvider,
		OpenResolutions $resolutions
	)
	{
		$this->resolutions = $resolutions;
		$this->containers = new Subtypes(NetteContainer::class);
		$this->passedArguments = new PassedArguments($reflectionProvider);
		$this->shapes = $shapes;
		$this->questions = $questions;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->catalogReader = $catalogReader;
	}

	public function getResolutions(): OpenResolutions
	{
		return $this->resolutions;
	}

	/**
	 * Clears the per-file caches when the analysed file changes, bounding their memory to the current file.
	 */
	private function evictOnFileChange(string $file): void
	{
		if ($this->currentFile === $file) {
			return;
		}

		$this->currentFile = $file;
		$this->fileClassesCache = [];
		$this->methodBodyNodeCache = [];
		$this->ownerAndEnclosingCache = [];
	}

	/**
	 * @param callable(): ShapeAnswer $ask
	 */
	private function answer(callable $ask): ShapeAnswer
	{
		$answer = $ask();
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function trackDependencies(DependencyTracker $tracker, callable $compute)
	{
		return $this->cache->trackDependencies($tracker, $compute);
	}

	public function resolveFromFormShapeReceiver(
		FormShapeType $receiverType,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$formShape = $receiverType->getFormShape();
		$args = $methodCall->getArgs();
		if (count($args) < 1) {
			return null;
		}

		$consts = ComponentPath::argumentNames($methodCall, $scope);
		if (count($consts) === 1) {
			$segments = ComponentPath::split($consts[0]);
			$chain = array_merge([''], $segments);

			return $this->walk($formShape, $chain, $scope);
		}

		if ($consts !== []) {
			$named = $this->unionOfNamedChildren($formShape, $consts, $scope);
			if ($named !== null) {
				return $named;
			}
		}

		// A name that is not a constant is answered as IComponent before this model is asked.
		return null;
	}

	/**
	 * @param non-empty-list<string> $names
	 */
	private function unionOfNamedChildren(FormShape $formShape, array $names, Scope $scope): ?Type
	{
		$types = [];
		foreach ($names as $name) {
			$type = $this->walk($formShape, array_merge([''], ComponentPath::split($name)), $scope);
			if ($type === null) {
				return null;
			}

			$types[] = $type;
		}

		return TypeCombinator::union(...$types);
	}

	public function resolveImmediateChildren(Expr $receiver, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$types = [];
		foreach ($this->shapesForIterator($receiver, $scope) ?? [] as $shape) {
			$children = $this->immediateChildrenUnion($shape);
			if ($children === null) {
				return null;
			}

			$types[] = $children;
		}

		return $types === [] ? null : TypeCombinator::union(...$types);
	}

	public function resolveLeafControls(Expr $receiver, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$types = [];
		foreach ($this->shapesForIterator($receiver, $scope) ?? [] as $shape) {
			$own = [];
			if (!$this->collectLeafControls($shape, $own) || $own === []) {
				return null;
			}

			$types = [...$types, ...$own];
		}

		if ($types === []) {
			return null;
		}

		return count($types) === 1 ? $types[0] : TypeCombinator::union(...$types);
	}

	/**
	 * The union of the immediate children of a closed shape, never where it has none.
	 *
	 * @return Type|null null where a child cannot be typed or the shape is open
	 */
	public function immediateChildrenOf(FormShape $shape): ?Type
	{
		if ($shape->getUnknown()->getReasons() !== []) {
			return null;
		}

		return $shape->getSlots() === []
			&& $shape->getContainers() === []
			&& $shape->getReplicators() === []
			&& $shape->getComponentTypes() === []
			? new NeverType()
			: $this->immediateChildrenUnion($shape);
	}

	/**
	 * The union of every immediate child type for getComponents().
	 *
	 * @return Type|null null when a child cannot be typed (an untyped slot, a classless container, a replicator with no recorded class)
	 */
	private function immediateChildrenUnion(FormShape $shape): ?Type
	{
		$componentTypes = $shape->getComponentTypes();
		$types = [];

		foreach ($shape->getSlots() as $slot) {
			$slotType = $slot->getControlType();
			if ($slotType === null) {
				return null;
			}

			$types[] = $slotType;
		}

		foreach ($shape->getContainers() as $container) {
			$childClass = $container->getClassName();
			if ($childClass === null) {
				return null;
			}

			$types[] = FormShapeProjector::isUsableInnerShape($container)
				? new FormShapeType($childClass, $container)
				: new ObjectType($childClass);
		}

		foreach ($shape->getReplicators() as $name => $replicator) {
			$childClass = $componentTypes[$name] ?? null;
			if ($childClass === null) {
				return null;
			}

			$types[] = new ObjectType(ltrim($childClass, '\\'));
		}

		$structural = $shape->getSlots() + $shape->getContainers() + $shape->getReplicators();
		foreach ($componentTypes as $name => $childClass) {
			if (!isset($structural[$name])) {
				$types[] = new ObjectType(ltrim($childClass, '\\'));
			}
		}

		if ($types === []) {
			return null;
		}

		return count($types) === 1 ? $types[0] : TypeCombinator::union(...$types);
	}

	/**
	 * Collects every leaf control type recursively.
	 *
	 * @param list<Type> $types
	 * @return bool false when the set may be incomplete (an open shape, an unknown-typed slot, an opaque non-structural child)
	 */
	private function collectLeafControls(FormShape $shape, array &$types): bool
	{
		$complete = $shape->getUnknown()->getReasons() === [];

		foreach ($shape->getSlots() as $slot) {
			$slotType = $slot->getControlType();
			if ($slotType !== null) {
				$types[] = $slotType;
			} else {
				$complete = false;
			}
		}

		$structural = $shape->getSlots() + $shape->getContainers() + $shape->getReplicators();
		foreach ($shape->getComponentTypes() as $name => $childClass) {
			if (!isset($structural[$name])) {
				$complete = false;
			}
		}

		foreach ($shape->getContainers() as $container) {
			if (!$this->collectLeafControls($container, $types)) {
				$complete = false;
			}
		}

		foreach ($shape->getReplicators() as $replicator) {
			if (!$this->collectLeafControls($replicator->getInner(), $types)) {
				$complete = false;
			}
		}

		return $complete;
	}

	/**
	 * The closed shapes behind an iterator-method receiver: resolved from the expression, or carried by a FormShapeType
	 * or a union of them (a form held in a variable, containers getComponents() yielded and instanceof narrowed).
	 *
	 * @return non-empty-list<FormShape>|null null where one shape is open, so the declared iterator type stands
	 */
	private function shapesForIterator(Expr $receiver, Scope $scope): ?array
	{
		$shape = $this->resolveComponentShape($receiver, $scope);
		if ($shape !== null) {
			return $shape->getUnknown()->getReasons() === [] ? [$shape] : null;
		}

		$receiverType = $scope->getType($receiver);
		$shapes = [];
		foreach ($receiverType instanceof UnionType ? $receiverType->getTypes() : [$receiverType] as $member) {
			if (!$member instanceof FormShapeType || $member->getFormShape()->getUnknown()->getReasons() !== []) {
				return null;
			}

			$shapes[] = $member->getFormShape();
		}

		return $shapes === [] ? null : $shapes;
	}

	public function resolveReplicatorInnerObject(Expr $receiver, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$chain = [];
		$res = $this->unwind($receiver, $scope, $chain);
		if ($res === null) {
			return null;
		}

		[$rootVar, $chain] = $res;
		if ($chain === []) {
			$type = $scope->getType($rootVar);

			return $type instanceof FormReplicatorType ? $type->getRowType() : null;
		}

		$chain[] = self::REPLICATOR_OFFSET_SENTINEL;

		return $this->resolveForRoot($rootVar, $chain, $scope);
	}

	public function resolveReplicatorInnerShape(Expr $receiver, Scope $scope): ?FormShape
	{
		$this->evictOnFileChange($scope->getFile());

		$type = $this->resolveReplicatorInnerObject($receiver, $scope);
		if ($type instanceof FormShapeType) {
			return $type->getFormShape();
		}

		return null;
	}

	public function resolveFromStore(MethodCall $methodCall, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$names = ComponentPath::argumentNames($methodCall, $scope);
		if (count($names) > 1) {
			$named = [];
			foreach ($names as $name) {
				$type = $this->resolveStoreChain($methodCall->var, ComponentPath::split($name), $scope);
				if ($type === null) {
					$named = null;

					break;
				}

				$named[] = $type;
			}

			if ($named !== null) {
				return TypeCombinator::union(...$named);
			}
		}

		$chain = [];
		if (!$this->componentAccessKey($methodCall, $scope, $chain)) {
			return null;
		}

		return $this->resolveStoreChain($methodCall->var, $chain, $scope);
	}

	/**
	 * @param list<string> $chain
	 */
	private function resolveStoreChain(Expr $var, array $chain, Scope $scope): ?Type
	{
		$root = $this->peel($var, $scope, $chain);
		if ($root === null || $chain === []) {
			return null;
		}

		if ($root instanceof PropertyFetch) {
			$shape = $this->propertyRootShape($root, $scope);
			if ($shape !== null) {
				return $this->walk($shape, array_merge([''], $chain), $scope);
			}
		}

		return $root instanceof Variable
			? $this->resolveForRoot($root, $chain, $scope)
			: $this->receiverClassWalk($root, $chain, $scope);
	}

	/**
	 * The class's answer for a component of a receiver no local names (a property, a call's result), typed as one
	 * component holder class that is no form, as for `$this` in that class.
	 *
	 * @param list<string> $chain
	 */
	private function receiverClassWalk(Expr $root, array $chain, Scope $scope): ?Type
	{
		$classes = $scope->getType($root)->getObjectClassReflections();
		if (
			count($classes) !== 1
			|| !$classes[0]->is(IContainer::class)
			|| $classes[0]->is(NetteContainer::class)
			|| !ComponentPath::isValidSegment($chain[0])
		) {
			return null;
		}

		$shape = $this->componentAt($classes[0]->getName(), $chain);

		return $shape === null ? null : $this->walk($shape, $chain, $scope);
	}

	/**
	 * Peels the `getComponent('x')`, `offsetGet('x')` and `['x']` hops off the expression, unshifting each name onto
	 * $chain, and returns the root left underneath, which it does not judge.
	 *
	 * @param list<string> $chain
	 * @return Expr|null null where a hop is unreadable (a `$form[]` push, an argumentless access call)
	 */
	private function peel(Expr $cur, Scope $scope, array &$chain): ?Expr
	{
		while (true) {
			if ($cur instanceof MethodCall && $this->isComponentAccessCall($cur)) {
				if (!$this->componentAccessKey($cur, $scope, $chain)) {
					return null;
				}

				$cur = $cur->var;

				continue;
			}

			if ($cur instanceof ArrayDimFetch) {
				if ($cur->dim === null) {
					return null;
				}

				$consts = ComponentPath::offsetNames($scope->getType($cur->dim));
				if (count($consts) === 1) {
					array_unshift($chain, ...ComponentPath::split($consts[0]));
				} else {
					array_unshift($chain, self::REPLICATOR_OFFSET_SENTINEL);
				}

				$cur = $cur->var;

				continue;
			}

			break;
		}

		return $cur;
	}

	/**
	 * peel() for a Variable root, which every store-backed resolution is written against.
	 *
	 * @param  list<string> $chain
	 * @return array{0: Variable, 1: list<string>}|null
	 */
	private function unwind(Expr $cur, Scope $scope, array $chain): ?array
	{
		$root = $this->peel($cur, $scope, $chain);

		return $root instanceof Variable ? [$root, $chain] : null;
	}

	/**
	 * A child of a form read at one point of a body is read there too.
	 *
	 * @param FormShapeType|FormReplicatorType $root
	 */
	private static function positionedLike(Type $root, ?Type $child): ?Type
	{
		return $child !== null && $root->isPositional() ? FormShapeType::positioned($child) : $child;
	}

	/**
	 * @param list<string> $chain
	 */
	private function resolveForRoot(Variable $node, array $chain, Scope $scope): ?Type
	{
		if ($node->name === 'this') {
			if (!$scope->isInClass()) {
				return null;
			}

			$thisShape = $this->componentAt($scope->getClassReflection()->getName(), $chain);

			return $thisShape === null ? null : $this->walk($thisShape, $chain, $scope);
		}

		$type = $scope->getType($node);
		if ($type instanceof FormShapeType) {
			return self::positionedLike($type, $this->walk($type->getFormShape(), array_merge([''], $chain), $scope));
		}

		if ($type instanceof FormReplicatorType) {
			if ($chain[0] === self::REPLICATOR_OFFSET_SENTINEL) {
				return $this->walk(
					$type->getRowType()->getFormShape(),
					array_merge([''], array_slice($chain, 1)),
					$scope,
				);
			}

			return in_array(self::REPLICATOR_OFFSET_SENTINEL, $chain, true)
				? null
				: self::positionedLike($type, $type->pathType($chain));
		}

		// A component owner the variable holds, never a form: a form's components are its own shape, not a component of it.
		$isForm = (new ObjectType(NetteContainer::class))->isSuperTypeOf($type);
		$classes = $isForm->no() ? $type->getObjectClassNames() : [];
		$shape = count($classes) === 1 ? $this->componentAt($classes[0], $chain) : null;
		if ($shape !== null) {
			return $this->walk($shape, $chain, $scope);
		}

		if (!is_string($node->name)) {
			return null;
		}

		$held = $this->paramShapeForVariable($node, $scope)
			?? $this->eventCallbackFormParamShape($node, $scope)
			?? $this->heldLocal($node, $scope);

		return $held === null ? null : $this->walk($held, array_merge([$node->name], $chain), $scope);
	}

	/**
	 * A local holding a container the trace knows, a container of a form the body built included
	 * (`$c = $form->addContainer('c')`).
	 */
	private function heldLocal(Variable $node, Scope $scope): ?FormShape
	{
		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if (
			!is_string($node->name)
			|| $node->name === 'this'
			|| $class === null
			|| !$function instanceof MethodReflection
		) {
			return null;
		}

		$answer = $this->shapes->local($class->getName(), $function->getName(), $node->name, $node->getStartFilePos());
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer->getControl() === null ? $answer->getShape() : null;
	}

	/**
	 * Whether a captured local is a form of the body itself, taken at the runs of a closure certainly running in place.
	 */
	public function isReadInPlace(Variable $node, Scope $scope): bool
	{
		$answer = is_string($node->name)
			? (new BodyReads($this->shapes, $this->cache))->read($node->name, $node->getStartFilePos(), $scope)
			: null;

		return $answer !== null && $answer->isInPlace() && $answer->isCreated();
	}

	private function isComponentAccessCall(MethodCall $call): bool
	{
		if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
			return false;
		}

		$n = $call->name->toString();

		return $n === 'offsetGet' || $n === 'getComponent';
	}

	/**
	 * @param list<string> $chain
	 */
	private function componentAccessKey(MethodCall $call, Scope $scope, array &$chain): bool
	{
		$args = $call->getArgs();
		if (count($args) < 1) {
			return false;
		}

		$consts = ComponentPath::argumentNames($call, $scope);
		if (count($consts) === 1) {
			array_unshift($chain, ...ComponentPath::split($consts[0]));
		} else {
			array_unshift($chain, self::REPLICATOR_OFFSET_SENTINEL);
		}

		return true;
	}

	/**
	 * @param list<string> $chain
	 */
	private function walk(
		FormShape $shape,
		array $chain,
		Scope $scope,
		bool $hopped = false,
		?RecursionCtx $ctx = null
	): ?Type
	{
		if ($chain === []) {
			return null; // @codeCoverageIgnore every caller passes a non-empty chain
		}

		$count = count($chain);
		if ($count === 1) {
			if ($chain[0] === self::REPLICATOR_OFFSET_SENTINEL) {
				return new ObjectType(IComponent::class); // @codeCoverageIgnore a lone segment is always a valid name
			}

			// The form itself wraps its shape, so offset presence, the getValues() projection and FormShapeUnknownAccessRule
			// work on `$control['form']`; an empty open shape recorded nothing and stays the bare class.
			if ($shape->getClassName() === null) {
				return null;
			}

			return FormShapeProjector::isUsableInnerShape($shape)
			? new FormShapeType($shape->getClassName(), $shape)
			: new ObjectType($shape->getClassName());
		}

		if ($ctx === null) {
			$ctx = new RecursionCtx();
		}

		$current = $shape;
		$row = false;
		$i = 1;
		while ($i <= $count - 2) {
			$replicators = $current->getReplicators();
			if (isset($replicators[$chain[$i]]) && isset($chain[$i + 1])) {
				// A non-constant offset is a row: only this arm swaps to the row shape, keeping the recursion context and classHop().
				if ($chain[$i + 1] === self::REPLICATOR_OFFSET_SENTINEL) {
					$inner = $this->replicatorInnerShape($current, $chain[$i], $ctx);
					if ($inner === null) {
						return null;
					}

					$ctx = $ctx->descend(self::replicatorIdentity($current->getClassName(), $chain[$i]));
					$current = $inner;
					$row = true;
					$i += 2;

					continue;
				}

				// A named remainder goes to the shared walk, which decides between a row (a decimal name) and an own child of the
				// replicator; a name it cannot prove, an ErrorType and a remainder holding a sentinel fall through to the arms below.
				$rest = [$chain[$i], ...array_slice($chain, $i + 1)];
				if (!in_array(self::REPLICATOR_OFFSET_SENTINEL, $rest, true)) {
					$ownType = FormShapeProjector::offsetPath($current, $rest);
					if ($ownType !== null && !$ownType instanceof ErrorType) {
						return $ownType;
					}
				}
			}

			$containers = $current->getContainers();
			if (!isset($containers[$chain[$i]])) {
				return $this->classHop($current, $chain[$i], array_slice($chain, $i + 1), $scope, $hopped, $ctx);
			}

			$current = $containers[$chain[$i]];
			$row = false;
			$i++;
		}

		if ($i >= $count) {
			if ($current->getClassName() === null) {
				return null;
			}

			// The open row of a replicator whose row factory is unresolved is still the row (isRowShape()).
			return FormShapeProjector::isUsableInnerShape($current) || $row && FormShapeProjector::isRowShape($current)
			? new FormShapeType($current->getClassName(), $current)
			: new ObjectType($current->getClassName());
		}

		// The leaf arm answers a component-tree lookup, which throws: it refuses no name and never yields an ErrorType,
		// degrading through classHop() to null. It stays apart from FormShapeProjector::offset()/childType(), which answer
		// the same lookup for another root, and agrees with them on the channel order (container and slot channels unioned
		// when both name the leaf, the replicator channel in neither) and on the isUsableInnerShape() gate; classHop()
		// through createComponent<Name>() factories is its own.
		$leaf = $chain[$count - 1];
		// A computed name is not narrowed to the children the shape knows: another package may have added the one read.
		if ($leaf === self::REPLICATOR_OFFSET_SENTINEL) {
			return new ObjectType(IComponent::class);
		}

		$containers = $current->getContainers();
		$slots = $current->getSlots();
		$containerType = null;
		if (isset($containers[$leaf])) {
			$child = $containers[$leaf];
			if ($child->getClassName() !== null) {
				$containerType = FormShapeProjector::isUsableInnerShape($child)
				? new FormShapeType($child->getClassName(), $child)
				: new ObjectType($child->getClassName());
			}
		}

		$leafSlot = $slots[$leaf] ?? null;
		$slotType = $leafSlot !== null && !$leafSlot->isTypeOpaque() && $leafSlot->getControlClasses() !== null
			? $leafSlot->getControlType()
			: null;

		if ($containerType !== null && $slotType !== null) {
			return TypeCombinator::union($containerType, $slotType);
		}

		if ($containerType !== null) {
			return $containerType;
		}

		if ($slotType !== null) {
			$other = FormShapeProjector::valuelessOther($current, $leaf);

			return $other === null ? $slotType : TypeCombinator::union($slotType, $other);
		}

		$replicatorsAtLeaf = $current->getReplicators();
		$componentTypes = $current->getComponentTypes();
		if (isset($componentTypes[$leaf])) {
			if (isset($replicatorsAtLeaf[$leaf])) {
				$inner = $replicatorsAtLeaf[$leaf]->getInner();
				if (FormShapeProjector::isRowShape($inner)) {
					// The leaf is the replicator itself: FormReplicatorType keeps its own class, which
					// ReplicatorMethodReturnTypeExtension matches on, where FormShapeType would pair it with the row's shape.
					$replicatorType = FormShapeProjector::replicatorType($current, $leaf, $replicatorsAtLeaf[$leaf]);
					if ($replicatorType !== null) {
						return $replicatorType;
					}
				}

				return new ReplicatorObjectType($componentTypes[$leaf]);
			}

			return new ObjectType($componentTypes[$leaf]);
		}

		return $this->classHop($current, $leaf, [], $scope, $hopped, $ctx);
	}

	/**
	 * @param list<string> $rest
	 */
	private function classHop(
		FormShape $current,
		string $segment,
		array $rest,
		Scope $scope,
		bool $hopped,
		?RecursionCtx $ctx = null
	): ?Type
	{
		if ($hopped || $current->getClassName() === null) {
			return null;
		}

		// A segment addComponent() could not register names no component, and ucfirst('') would find createComponent() itself.
		if (!ComponentPath::isValidSegment($segment)) {
			return null;
		}

		$class = new ObjectType($current->getClassName());
		$isComponentHost = (new ObjectType(NetteContainer::class))->isSuperTypeOf($class)->yes()
		|| (new ObjectType(UiComponent::class))->isSuperTypeOf($class)->yes();
		if (!$isComponentHost) {
			return null;
		}

		$chain = array_merge([$segment], $rest);
		$hopShape = $this->componentAt($current->getClassName(), $chain);
		if ($hopShape === null) {
			return null;
		}

		return $this->walk($hopShape, $chain, $scope, true, $ctx);
	}

	private function replicatorInnerShape(FormShape $current, string $name, RecursionCtx $ctx): ?FormShape
	{
		$inner = $current->getReplicators()[$name]->getInner();
		$className = $inner->getClassName();
		if ($className === null) {
			return null;
		}

		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf(
			new ObjectType(ltrim($className, '\\')),
		)->yes()
		) {
			return null; // @codeCoverageIgnore a replicator's row is always a forms container
		}

		if ($inner->getContainers() === []
			&& $inner->getSlots() === []
			&& $inner->getReplicators() === []
			&& $inner->getComponentTypes() === []
			&& !$inner->getUnknown()->hasUnknown()
		) {
			return null;
		}

		if ($ctx->exceedsCap()) {
			return null;
		}

		if ($ctx->alreadyVisited(self::replicatorIdentity($current->getClassName(), $name))) {
			return null;
		}

		return $inner;
	}

	private static function replicatorIdentity(?string $parentClassName, string $name): string
	{
		return sha1(($parentClassName ?? '') . '|' . $name);
	}

	/**
	 * The form `$button->getForm()` returns inside a button-event handler: a closure added to `onClick[]` of a chain off
	 * the form, or a method registered as `[$this, 'method']` there, the button being its first parameter.
	 */
	public function resolveButtonFormShape(MethodCall $call, Scope $scope): ?FormShape
	{
		$this->evictOnFileChange($scope->getFile());

		$classReflection = $scope->getClassReflection();
		$functionName = $scope->getFunctionName();
		if (
			!$call->name instanceof Identifier
			|| $call->name->toString() !== 'getForm'
			|| !$call->var instanceof Variable
			|| !is_string($call->var->name)
			|| $call->var->name === 'this'
			|| $call->isPartialFunctionApplication()
			|| !self::throwsByDefault($call)
			|| $classReflection === null
			|| $functionName === null
		) {
			return null;
		}

		$pair = $this->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null;
		}

		[, $enclosing] = $pair;

		$guardKey = "\0guard\0button\0" . $scope->getFile() . ':' . $call->getStartFilePos();
		if ($this->questions->guard($guardKey)) {
			return null;
		}

		$this->questions->enterGuard($guardKey);
		try {
			$closure = $this->capturingClosureFor($call->var, $enclosing);
			if ($closure !== null) {
				return $this->buttonClosureFormShape(
					$call->var,
					$closure,
					$enclosing,
					$classReflection->getName(),
					$scope,
				);
			}

			if (!$this->isButtonParam($enclosing->getParams()[0] ?? null, $call->var->name, $enclosing, $scope)) {
				return null;
			}

			$owner = $classReflection->getName();
			$answer = $this->answer(fn (): ShapeAnswer => $this->shapes->buttonForm($owner, $functionName));

			return $answer->getShape();
		} finally {
			OutsideStratum::leave($this->questions);
		}
	}

	private function buttonClosureFormShape(
		Variable $button,
		Closure $closure,
		ClassMethod $enclosing,
		string $ownerFqcn,
		Scope $scope
	): ?FormShape
	{
		if (
			!is_string($button->name)
			|| !$this->isButtonParam($closure->getParams()[0] ?? null, $button->name, $closure, $scope)
		) {
			return null;
		}

		$assign = $this->findEnclosingEventAssign($closure, $enclosing);
		if ($assign === null || $assign[1] !== RegistrationRecognizer::BUTTON_EVENT) {
			return null;
		}

		$recognizer = new RegistrationRecognizer();
		$returned = $recognizer->returnedVariableNames($enclosing);
		$root = $recognizer->eventReceiverRoot($assign[0], $enclosing, $returned);
		if ($root === null) {
			return null;
		}

		$methodName = $enclosing->name->toString();
		if (isset($returned[$root]) && strncmp($methodName, 'createComponent', 15) === 0) {
			return $this->classComponentShape($ownerFqcn, lcfirst((string) substr($methodName, 15)));
		}

		$read = (new NodeFinder())->findFirst(
			[$assign[0]],
			static fn (Node $node): bool => $node instanceof Variable && $node->name === $root,
		);
		$shape = $read === null ? null : $this->tracedLocalAt($ownerFqcn, $methodName, $root, $read->getStartFilePos());

		return $shape !== null && $this->isContainerShape($shape) ? $shape : null;
	}

	private function isContainerShape(FormShape $shape): bool
	{
		$className = $shape->getClassName();

		return !ReturnShapeSupport::isClassNameUnresolved($className)
			&& (new ObjectType(NetteContainer::class))->isSuperTypeOf(new ObjectType(ltrim($className, '\\')))->yes();
	}

	private function isButtonParam(?Node\Param $param, string $name, Node\FunctionLike $function, Scope $scope): bool
	{
		if ($param === null || !$param->var instanceof Variable || $param->var->name !== $name) {
			return false;
		}

		$type = $param->type instanceof Node\NullableType ? $param->type->type : $param->type;
		if (!$type instanceof Name) {
			return false;
		}

		if (!(new ObjectType(SubmitButton::class))->isSuperTypeOf(new ObjectType($scope->resolveName($type)))->yes()) {
			return false;
		}

		foreach ((new NodeFinder())->findInstanceOf($function->getStmts() ?? [], Assign::class) as $assign) {
			if ($assign->var instanceof Variable && $assign->var->name === $name) {
				return false;
			}
		}

		return true;
	}

	private static function throwsByDefault(MethodCall $call): bool
	{
		$args = $call->getArgs();
		if ($args === []) {
			return true;
		}

		return count($args) === 1
			&& $args[0]->value instanceof Node\Expr\ConstFetch
			&& $args[0]->value->name->toLowerString() === 'true';
	}

	public function resolveEventCallbackFormShape(Variable $node, Scope $scope): ?FormShape
	{
		$this->evictOnFileChange($scope->getFile());

		return $this->eventCallbackFormParamShape($node, $scope);
	}

	/**
	 * The on* event a closure parameter belongs to (e.g. 'onSuccess').
	 *
	 * @return string|null null when the variable is not a parameter of an on*-assigned closure
	 */
	public function eventCallbackName(Variable $node, Scope $scope): ?string
	{
		$this->evictOnFileChange($scope->getFile());

		if (!is_string($node->name) || !$scope->isInClass() || $scope->getFunctionName() === null) {
			return null; // @codeCoverageIgnore its caller resolved the closure's form first
		}

		$pair = $this->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null; // @codeCoverageIgnore its caller resolved the closure's form first
		}

		[, $enclosing] = $pair;

		$capturingClosure = $this->capturingClosureFor($node, $enclosing);
		if ($capturingClosure === null) {
			return null; // @codeCoverageIgnore its caller resolved the closure's form first
		}

		$assign = $this->findEnclosingEventAssign($capturingClosure, $enclosing);

		return $assign === null ? null : $assign[1];
	}

	private function capturingClosureFor(Variable $node, ClassMethod $enclosing): ?Closure
	{
		$varName = $node->name;
		foreach ($this->nodesInMethodBody($enclosing, Closure::class) as $closure) {
			$paramMatches = false;
			foreach ($closure->getParams() as $param) {
				if ($param->var instanceof Variable && $param->var->name === $varName) {
					$paramMatches = true;

					break;
				}
			}

			if (!$paramMatches) {
				continue;
			}

			foreach ((new NodeFinder())->findInstanceOf([$closure], Variable::class) as $v) {
				if ($v === $node) {
					return $closure;
				}
			}
		}

		return null;
	}

	/**
	 * Whether $expr sits lexically inside an onSuccess callback, where the form is valid.
	 */
	public function isOnSuccessContext(Expr $expr, Scope $scope): bool
	{
		return $this->enclosingEventName($expr, $scope) === 'onSuccess';
	}

	public function enclosingEventName(Expr $expr, Scope $scope): ?string
	{
		$this->evictOnFileChange($scope->getFile());

		return EventContextLocator::enclosingEventName($this->parser->parseFile($scope->getFile()), $expr);
	}

	public function isRuleCallbackContext(Expr $expr, Scope $scope): bool
	{
		$this->evictOnFileChange($scope->getFile());

		if (EventContextLocator::isInRuleCallback($this->parser->parseFile($scope->getFile()), $expr)) {
			return true;
		}

		// a method of the class handed to addRule(), addFilter() or addCondition() as a callable
		$ownerNode = $scope->isInClass() && $scope->getFunctionName() !== null ? $this->ownerClassNode($scope) : null;
		if (
			$ownerNode === null
			|| EventContextLocator::isInClosure($this->parser->parseFile($scope->getFile()), $expr)
		) {
			return false;
		}

		$method = $scope->getFunctionName();
		$class = $scope->getClassReflection()->getName();
		foreach ((new NodeFinder())->findInstanceOf($ownerNode->stmts, MethodCall::class) as $call) {
			$first = $call->getRawArgs()[0] ?? null;
			if (
				$first instanceof Node\Arg
				&& $call->name instanceof Identifier
				&& in_array($call->name->toLowerString(), ['addrule', 'addfilter', 'addcondition'], true)
				&& $this->callableTargetsMethod($first->value, $method, $class)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the enclosing method is registered as an onSuccess handler, `$x->onSuccess[] = [$this, 'method']` or
	 * `$this->method(...)`.
	 */
	public function isOnSuccessHandlerMethod(Scope $scope): bool
	{
		return in_array('onSuccess', $this->handlerMethodEvents($scope), true);
	}

	/**
	 * The events the enclosing method is registered for in its class: `$x->onError[] = [$this, 'method']` or
	 * `$this->method(...)`.
	 *
	 * @return list<string>
	 */
	public function handlerMethodEvents(Scope $scope): array
	{
		return array_keys($this->handlerMethodRegistrations($scope));
	}

	/**
	 * The events the enclosing method is registered for, each with the methods of its class registering it.
	 *
	 * @return array<string, list<string>>
	 */
	public function handlerMethodRegistrations(Scope $scope): array
	{
		$registrations = [];
		foreach ($this->handlerMethodAssigns($scope) as [$event, $registering]) {
			if (!in_array($registering, $registrations[$event] ?? [], true)) {
				$registrations[$event][] = $registering;
			}
		}

		return $registrations;
	}

	/**
	 * The events a values read at $at runs in, each with the object whose event it is (`$button` of
	 * `$button->onClick[] = ...`): the closure enclosing it, or else the enclosing method's registrations.
	 *
	 * @return list<array{string, Expr}>|null null outside an event handler
	 */
	public function handlerContextsAt(Expr $at, Scope $scope): ?array
	{
		$this->evictOnFileChange($scope->getFile());

		$ast = $this->parser->parseFile($scope->getFile());
		if (EventContextLocator::isInClosure($ast, $at)) {
			$registration = EventContextLocator::enclosingEventRegistration($ast, $at);

			return $registration === null ? null : [$registration];
		}

		$contexts = [];
		foreach ($this->handlerMethodAssigns($scope) as [$event, , $receiver]) {
			$contexts[] = [$event, $receiver];
		}

		return $contexts === [] ? null : $contexts;
	}

	/**
	 * @return array<Node\Stmt>
	 */
	public function fileStatements(Scope $scope): array
	{
		return $this->parser->parseFile($scope->getFile());
	}

	public function getPassedArguments(): PassedArguments
	{
		return $this->passedArguments;
	}

	public function enclosingFunctionAt(Expr $at, Scope $scope): ?FunctionLike
	{
		$this->evictOnFileChange($scope->getFile());

		$closure = EventContextLocator::innermostClosure($this->parser->parseFile($scope->getFile()), $at);
		if ($closure !== null) {
			return $closure;
		}

		if (!$scope->isInClass() || $scope->getFunctionName() === null) {
			return null;
		}

		$pair = $this->ownerAndEnclosing($scope);

		return $pair === null ? null : $pair[1];
	}

	/**
	 * @return list<array{string, string, Expr}> event, registering method, the object whose event it is
	 */
	private function handlerMethodAssigns(Scope $scope): array
	{
		$this->evictOnFileChange($scope->getFile());

		if (!$scope->isInClass() || $scope->getFunctionName() === null) {
			return [];
		}

		$ownerNode = $this->ownerClassNode($scope);
		if ($ownerNode === null) {
			return [];
		}

		$method = $scope->getFunctionName();
		$assigns = [];
		foreach ($ownerNode->getMethods() as $registering) {
			foreach ($this->nodesInMethodBody($registering, Assign::class) as $assign) {
				$var = $assign->var;
				if ($var instanceof ArrayDimFetch) {
					$var = $var->var;
				}

				if (!$var instanceof Node\Expr\PropertyFetch
					|| !$var->name instanceof Identifier
					|| !EventPropertyName::matches($var->name->toString())
					|| !$this->callableTargetsMethod($assign->expr, $method)
				) {
					continue;
				}

				$assigns[] = [$var->name->toString(), $registering->name->toString(), $var->var];
			}
		}

		return $assigns;
	}

	/**
	 * Whether the callable targets the method: `[$this, 'method']`, `$this->method(...)`, and with the class given
	 * `[self::class, 'method']`, `'Class::method'`, `self::method(...)`.
	 */
	private function callableTargetsMethod(Expr $expr, string $method, ?string $class = null): bool
	{
		$names = static fn (string $name): bool => $class !== null
			&& (in_array(strtolower($name), ['self', 'static'], true) || strcasecmp(ltrim($name, '\\'), $class) === 0);
		if (
			$expr instanceof Node\Expr\Array_
			&& count($expr->items) === 2
			&& $expr->items[1]->value instanceof String_
		) {
			$receiver = $expr->items[0]->value;

			return strcasecmp($expr->items[1]->value->value, $method) === 0
				&& (
					($receiver instanceof Variable && $receiver->name === 'this')
					|| (
						$receiver instanceof Node\Expr\ClassConstFetch
						&& $receiver->class instanceof Node\Name
						&& $names($receiver->class->toString())
					)
				);
		}

		if ($expr instanceof String_ && $class !== null && strpos($expr->value, '::') !== false) {
			[$named, $namedMethod] = explode('::', $expr->value, 2);

			return strcasecmp($namedMethod, $method) === 0 && $names($named);
		}

		if (
			$expr instanceof Node\Expr\StaticCall
			&& $expr->isPartialFunctionApplication()
			&& $expr->class instanceof Node\Name
			&& $expr->name instanceof Identifier
		) {
			return strcasecmp($expr->name->toString(), $method) === 0 && $names($expr->class->toString());
		}

		return $expr instanceof MethodCall
		&& $expr->isPartialFunctionApplication()
		&& $expr->var instanceof Variable
		&& $expr->var->name === 'this'
		&& $expr->name instanceof Identifier
		&& strcasecmp($expr->name->toString(), $method) === 0;
	}

	public function resolveFormShapeFromExpression(Expr $expr, Scope $scope): ?FormShape
	{
		$this->evictOnFileChange($scope->getFile());

		$type = $scope->getType($expr);
		if ($type instanceof FormShapeType) {
			return $type->getFormShape();
		}

		// A bare form variable of an onSuccess handler resolves to the registration form's stored shape.
		if ($expr instanceof Variable && is_string($expr->name) && $expr->name !== 'this') {
			$handlerShape = $this->eventCallbackFormParamShape($expr, $scope)
			?? $this->paramShapeForVariable($expr, $scope);
			if ($handlerShape !== null) {
				return $handlerShape;
			}
		}

		$chain = [];
		$root = $this->peel($expr, $scope, $chain);
		if ($root === null) {
			return null;
		}

		if ($root instanceof PropertyFetch) {
			$propertyShape = $this->propertyRootShape($root, $scope);

			return $propertyShape === null ? null : $this->descendShape($propertyShape, $chain, 0);
		}

		if (!$root instanceof Variable || $chain === [] || $root->name !== 'this' || !$scope->isInClass()) {
			return null;
		}

		$shape = $this->componentAt($scope->getClassReflection()->getName(), $chain);
		if ($shape === null) {
			return null;
		}

		return $this->descendShape($shape, $chain, 1);
	}

	/**
	 * `$this->prop` as a form root: the property's own shape, so a chain off it descends from index 0. Another receiver
	 * resolves to nothing, and a receiver not typed as a Nette container never reaches the resolver.
	 */
	private function propertyRootShape(PropertyFetch $root, Scope $scope): ?FormShape
	{
		if (!$root->var instanceof Variable
			|| $root->var->name !== 'this'
			|| !$root->name instanceof Identifier
			|| !$scope->isInClass()
		) {
			return null;
		}

		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf($scope->getType($root))->yes()) {
			return null;
		}

		return $this->classPropertyShape(
			$scope->getClassReflection()->getName(),
			$root->name->toString(),
		);
	}

	/**
	 * The shape of a property-held form, computed by the index twin on demand and kept in the store through
	 * loadInterprocedural(); a property of vendor code has none.
	 */
	private function classPropertyShape(string $ownerFqcn, string $property): ?FormShape
	{
		$answer = $this->answer(fn (): ShapeAnswer => $this->shapes->property($ownerFqcn, $property));

		return $answer->getShape();
	}

	/**
	 * The full shape of a component expression for dumpComponent: a form's own, or a synthetic parent of the shapes of a
	 * UI component's createComponent<Name>() factories, open for the children added otherwise.
	 *
	 * @return FormShape|null null for anything else
	 */
	public function resolveComponentShape(Expr $expr, Scope $scope): ?FormShape
	{
		$this->evictOnFileChange($scope->getFile());

		$shape = $this->resolveFormShapeFromExpression($expr, $scope);
		if ($shape !== null) {
			return $shape;
		}

		return $this->createComponentChildrenShape($scope->getType($expr));
	}

	private function createComponentChildrenShape(Type $componentType): ?FormShape
	{
		if (!(new ObjectType(UiComponent::class))->isSuperTypeOf($componentType)->yes()) {
			return null;
		}

		$containers = [];
		$componentTypes = [];
		$componentTypePresence = [];
		foreach ($componentType->getObjectClassReflections() as $classReflection) {
			$ownerFqcn = $classReflection->getName();
			foreach ($this->createComponentChildNames($classReflection) as $childName) {
				if (isset($containers[$childName])) {
					continue;
				}

				$childShape = $this->classComponentShape($ownerFqcn, $childName);
				if ($childShape === null) {
					continue;
				}

				$containers[$childName] = $childShape;
				if ($childShape->getClassName() !== null) {
					$componentTypes[$childName] = $childShape->getClassName();
					// Recorded at the container's certainty, as a declared factory's child cannot be conditionally absent.
					$componentTypePresence[$childName] = Certainty::HAPPENS;
				}
			}
		}

		if ($containers === []) {
			return null;
		}

		$objectClassNames = $componentType->getObjectClassNames();

		return (new FormShape(
			$objectClassNames === [] ? null : $objectClassNames[0],
			[],
			$containers,
			[],
			new UnknownInfo(),
			[],
			[],
			[],
			$componentTypes,
			$componentTypePresence,
		))->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED);
	}

	/**
	 * @return list<string>
	 */
	private function createComponentChildNames(ClassReflection $classReflection): array
	{
		$names = [];
		foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
			$methodName = $method->getName();
			if (strncmp($methodName, 'createComponent', 15) !== 0 || strlen($methodName) === 15) {
				continue;
			}

			$names[] = lcfirst((string) substr($methodName, 15));
		}

		return $names;
	}

	/**
	 * getValues() of a wizard component: a constant array keyed by step number, each entry, optional as a step may
	 * be skipped, the step form's values.
	 *
	 * @return Type|null null when the receiver is not a wizard
	 */
	public function resolveWizardValuesType(Expr $receiver, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		$receiverType = $scope->getType($receiver);
		$meta = $this->wizardMeta($receiverType);
		if ($meta === null) {
			return null;
		}

		$steps = $this->wizardStepShapes($receiverType, $meta);
		if ($steps === []) {
			return null;
		}

		$builder = ConstantArrayTypeBuilder::createEmpty();
		foreach ($steps as $n => $shape) {
			$builder->setOffsetValueType(
				new ConstantIntegerType($n),
				$this->wizardStepValuesType($shape),
				true,
			);
		}

		return $builder->getArray();
	}

	/**
	 * The per-step form shapes of a wizard, keyed by ascending step number, for dumpComponent.
	 *
	 * @return array<int, FormShape|null>|null null for a step whose form cannot be shaped; null when the receiver is not a wizard
	 */
	public function resolveWizardStepShapes(Expr $receiver, Scope $scope): ?array
	{
		$this->evictOnFileChange($scope->getFile());

		$receiverType = $scope->getType($receiver);
		$meta = $this->wizardMeta($receiverType);
		if ($meta === null) {
			return null;
		}

		$steps = $this->wizardStepShapes($receiverType, $meta);

		return $steps === [] ? null : $steps;
	}

	private function wizardMeta(Type $receiverType): ?WizardMeta
	{
		foreach ($receiverType->getObjectClassNames() as $className) {
			$meta = $this->catalogReader->wizardMetaForClass($className);
			if ($meta !== null) {
				return $meta;
			}
		}

		return null;
	}

	/**
	 * The forms of createStep1(), createStep2(), … up to the first absent one, shaped as createComponent<Name>() is.
	 *
	 * @return array<int, FormShape|null> null for a step that cannot be shaped
	 */
	private function wizardStepShapes(Type $receiverType, WizardMeta $meta): array
	{
		$steps = [];
		for ($n = 1; $n <= self::WIZARD_MAX_STEPS; $n++) {
			$method = $meta->getStepMethodPrefix() . $n;
			if (!$receiverType->hasMethod($method)->yes()) {
				break;
			}

			$steps[$n] = $this->stepShape($receiverType, $method);
		}

		return $steps;
	}

	private function wizardStepValuesType(?FormShape $shape): Type
	{
		if ($shape === null) {
			return new MixedType();
		}

		return FormValuesProjector::mapped(
			$shape,
			static fn (string $class): Type => new ObjectType($class),
			static fn (): Type => FormValuesProjector::projectObject($shape, ArrayHash::class),
		);
	}

	/**
	 * The value type of a single control access (`$container['key']`), the member of `$container->getValues()` it matches.
	 */
	public function resolveControlValueType(Expr $controlAccess, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		[$parent, $key] = $this->splitContainerOffset($controlAccess, $scope);
		if ($parent === null) {
			return null;
		}

		$shape = $this->resolveFormShapeFromExpression($parent, $scope);
		if ($shape === null) {
			return null;
		}

		$value = FormValuesProjector::member($shape, $key);

		return $value instanceof ErrorType ? null : $value;
	}

	/**
	 * @return array{0: Expr, 1: string}|array{0: null, 1: null}
	 */
	private function splitContainerOffset(Expr $expr, Scope $scope): array
	{
		if ($expr instanceof ArrayDimFetch && $expr->dim !== null) {
			$consts = ComponentPath::offsetNames($scope->getType($expr->dim));
			if (count($consts) === 1) {
				return [$expr->var, $consts[0]];
			}
		}

		if ($expr instanceof MethodCall && $this->isComponentAccessCall($expr)) {
			$args = $expr->getArgs();
			if (count($args) === 1) {
				$consts = ComponentPath::argumentNames($expr, $scope);
				if (count($consts) === 1) {
					return [$expr->var, $consts[0]];
				}
			}
		}

		return [null, null];
	}

	/**
	 * @param list<string> $chain
	 */
	private function descendShape(FormShape $shape, array $chain, int $i): ?FormShape
	{
		$count = count($chain);
		while ($i < $count) {
			$containers = $shape->getContainers();
			if (!isset($containers[$chain[$i]])) {
				return null;
			}

			$shape = $containers[$chain[$i]];
			$i++;
		}

		return $shape->getClassName() === null ? null : $shape;
	}

	private function ownerClassNode(Scope $scope): ?Class_
	{
		$this->evictOnFileChange($scope->getFile());

		if (!$scope->isInClass()) {
			return null; // @codeCoverageIgnore every caller checks the scope is in a class
		}

		$name = $scope->getClassReflection()->getName();
		foreach ($this->fileClasses($scope->getFile()) as $class) {
			if (DeclaredNames::ofClass($class) === $name) {
				return $class;
			}
		}

		return null;
	}

	/**
	 * @return list<Class_>
	 */
	private function fileClasses(string $file): array
	{
		$this->cache->recorder()->record($file);

		if (isset($this->fileClassesCache[$file])) {
			return $this->fileClassesCache[$file];
		}

		$classes = array_values((new NodeFinder())->findInstanceOf($this->parser->parseFile($file), Class_::class));
		$this->fileClassesCache[$file] = $classes;

		return $classes;
	}

	/**
	 * @template T of Node
	 * @param class-string<T> $class
	 * @return array<T>
	 */
	private function nodesInMethodBody(ClassMethod $method, string $class): array
	{
		$id = spl_object_id($method);
		if (!isset($this->methodBodyNodeCache[$id])) {
			$this->methodBodyNodeCache[$id] = ['m' => $method, 'nodes' => []];
		}

		if (!isset($this->methodBodyNodeCache[$id]['nodes'][$class])) {
			$this->methodBodyNodeCache[$id]['nodes'][$class] = (new NodeFinder())->findInstanceOf(
				$method->getStmts() ?? [],
				$class,
			);
		}

		/** @var array<T> $found */
		$found = $this->methodBodyNodeCache[$id]['nodes'][$class];

		return $found;
	}

	private function enclosingMethod(Class_ $ownerClass, Scope $scope): ?ClassMethod
	{
		$this->evictOnFileChange($scope->getFile());

		$functionName = $scope->getFunctionName();
		if ($functionName === null) {
			return null; // @codeCoverageIgnore every caller checks the scope is in a function
		}

		foreach ($ownerClass->getMethods() as $method) {
			if ($method->name->toString() === $functionName) {
				return $method;
			}
		}

		return null;
	}

	/**
	 * @return array{0: Class_, 1: ClassMethod}|null
	 */
	public function ownerAndEnclosing(Scope $scope): ?array
	{
		$this->evictOnFileChange($scope->getFile());
		if (!$scope->isInClass()) {
			return null; // @codeCoverageIgnore every caller checks the scope is in a class
		}

		$key = $scope->getClassReflection()->getName() . "\0" . $scope->getFunctionName();
		if (array_key_exists($key, $this->ownerAndEnclosingCache)) {
			$this->cache->recorder()->record($scope->getFile());

			return $this->ownerAndEnclosingCache[$key];
		}

		$ownerNode = $this->ownerClassNode($scope);
		$enclosing = $ownerNode === null ? null : $this->enclosingMethod($ownerNode, $scope);

		return $this->ownerAndEnclosingCache[$key] = $ownerNode === null || $enclosing === null
			? null
			: [$ownerNode, $enclosing];
	}

	private function eventCallbackFormParamShape(Variable $node, Scope $scope): ?FormShape
	{
		if (!is_string($node->name) || !$scope->isInClass() || $scope->getFunctionName() === null) {
			return null;
		}

		$pair = $this->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null;
		}

		[, $enclosing] = $pair;

		$capturingClosure = $this->capturingClosureFor($node, $enclosing);
		if ($capturingClosure === null) {
			return null;
		}

		$assign = $this->findEnclosingEventAssign($capturingClosure, $enclosing);
		if ($assign === null) {
			return null;
		}

		// Guarded: walking the building method types the calls in this closure, which re-enters this resolution.
		$guardKey = "\0guard\0event\0" . $scope->getFile() . ':' . $capturingClosure->getStartFilePos();
		if ($this->questions->guard($guardKey)) {
			return null;
		}

		$this->questions->enterGuard($guardKey);
		try {
			return $this->eventAssignFormShape($assign, $enclosing, $scope);
		} finally {
			OutsideStratum::leave($this->questions);
		}
	}

	/**
	 * @param array{0: Expr, 1: string} $assign
	 */
	private function eventAssignFormShape(array $assign, ClassMethod $enclosing, Scope $scope): ?FormShape
	{
		$shape = $this->eventAssignBuiltShape($assign, $enclosing, $scope);
		$methodName = $enclosing->name->toString();
		$classReflection = $scope->getClassReflection();
		if (
			$shape !== null
			&& $assign[0] instanceof Variable
			&& is_string($assign[0]->name)
			&& (
				strncmp($methodName, 'createComponent', 15) !== 0
				|| !$this->returnsVariable($enclosing, $assign[0]->name)
			)
		) {
			return $shape->withNameReason(UnknownReason::REGISTERED_OUTSIDE_FACTORY);
		}

		if (
			$shape === null
			|| !$assign[0] instanceof Variable
			|| !is_string($assign[0]->name)
			|| $classReflection === null
			|| strncmp($methodName, 'createComponent', 15) !== 0
			|| !$this->returnsVariable($enclosing, $assign[0]->name)
		) {
			return $shape;
		}

		$component = $this->classComponentShape($classReflection->getName(), lcfirst((string) substr($methodName, 15)));
		$componentClass = $component === null ? null : $component->getClassName();

		return $componentClass === null
			|| (new ObjectType(NetteContainer::class))->isSuperTypeOf(
				new ObjectType(ltrim($componentClass, '\\')),
			)->no()
			? $shape
			: $component;
	}

	private function returnsVariable(ClassMethod $method, string $name): bool
	{
		$inner = null;
		foreach ($this->nodesInMethodBody($method, Return_::class) as $return) {
			if (!$return->expr instanceof Variable || $return->expr->name !== $name) {
				continue;
			}

			$inner ??= ClosureScope::innerNodeIds($method->getStmts() ?? []);
			if (!isset($inner[spl_object_id($return)])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array{0: Expr, 1: string} $assign
	 */
	private function eventAssignBuiltShape(array $assign, ClassMethod $enclosing, Scope $scope): ?FormShape
	{
		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if (
			$assign[0] instanceof Variable
			&& is_string($assign[0]->name)
			&& $class !== null
			&& $function instanceof MethodReflection
		) {
			$traced = $this->tracedLocalAt(
				$class->getName(),
				$function->getName(),
				$assign[0]->name,
				$assign[0]->getStartFilePos(),
			);
			if ($traced !== null) {
				return $traced;
			}
		}

		$receiverType = self::enclosingType($assign[0], $scope);
		if ($receiverType instanceof FormShapeType) {
			return $receiverType->getFormShape();
		}

		$dimType = $assign[0] instanceof ArrayDimFetch && $assign[0]->dim !== null
			? self::enclosingType($assign[0]->dim, $scope)
			: null;
		if ($assign[0] instanceof ArrayDimFetch && $dimType !== null) {
			$componentNames = ComponentPath::offsetNames($dimType);
			if (count($componentNames) === 1) {
				$ownerClasses = $this->resolveReceiverClasses($assign[0]->var, $enclosing, $scope);
				if (count($ownerClasses) === 1) {
					$shape = $this->classComponentShape($ownerClasses[0], $componentNames[0]);
					if ($shape !== null) {
						return $shape;
					}
				}
			}
		}

		$classes = $this->resolveReceiverClasses($assign[0], $enclosing, $scope);
		if (count($classes) !== 1) {
			return null;
		}

		return $this->classComponentShape($classes[0], 'form');
	}

	/**
	 * @return list<string>
	 */
	private function resolveReceiverClasses(Expr $receiver, ClassMethod $enclosing, Scope $scope): array
	{
		$receiverType = self::enclosingType($receiver, $scope);
		$classes = $receiverType === null ? [] : $receiverType->getObjectClassNames();
		if ($classes !== []) {
			return $classes;
		}

		if (!$receiver instanceof Variable || !is_string($receiver->name)) {
			return [];
		}

		$varName = $receiver->name;
		foreach ($this->nodesInMethodBody($enclosing, Assign::class) as $assign) {
			if (!$assign->var instanceof Variable || $assign->var->name !== $varName) {
				continue;
			}

			$rhsType = self::enclosingType($assign->expr, $scope);
			$rhsClasses = $rhsType === null ? [] : $rhsType->getObjectClassNames();
			if ($rhsClasses !== []) {
				return $rhsClasses;
			}
		}

		return [];
	}

	/**
	 * The type of an expression of the method enclosing the closure the scope is in, where the closure's scope types it
	 * alike: it reads no variable but `$this`.
	 */
	private static function enclosingType(Expr $expr, Scope $scope): ?Type
	{
		foreach ((new NodeFinder())->findInstanceOf([$expr], Variable::class) as $variable) {
			if ($variable->name !== 'this') {
				return null;
			}
		}

		return $scope->getType($expr);
	}

	/**
	 * @return array{0: Expr, 1: string}|null  [receiver expression, event name]
	 */
	private function findEnclosingEventAssign(Closure $closure, ClassMethod $enclosing): ?array
	{
		foreach ($this->nodesInMethodBody($enclosing, Assign::class) as $assign) {
			if ($assign->expr !== $closure) {
				continue;
			}

			$var = $assign->var;
			if ($var instanceof ArrayDimFetch) {
				$var = $var->var;
			}

			if (!$var instanceof Node\Expr\PropertyFetch || !$var->name instanceof Identifier) {
				continue;
			}

			$propName = $var->name->toString();
			if (!EventPropertyName::matches($propName)) {
				continue;
			}

			return [$var->var, $propName];
		}

		// nette/forms 3.3: addSubmit($name, $caption, $onSubmit) appends $onSubmit to the button's onClick.
		if (self::addSubmitTakesAHandler()) {
			foreach ($this->nodesInMethodBody($enclosing, MethodCall::class) as $call) {
				if (
					$call->name instanceof Identifier
					&& $call->name->toLowerString() === 'addsubmit'
					&& !$call->isPartialFunctionApplication()
					&& self::onSubmitArgument($call) === $closure
				) {
					return [$call, RegistrationRecognizer::BUTTON_EVENT];
				}
			}
		}

		return null;
	}

	private static function addSubmitTakesAHandler(): bool
	{
		if (self::$addSubmitTakesAHandler === null) {
			$container = ReflectedClasses::find(NetteContainer::class);
			self::$addSubmitTakesAHandler = $container !== null
				&& $container->getNativeReflection()->getMethod('addSubmit')->getNumberOfParameters() >= 3;
		}

		return self::$addSubmitTakesAHandler;
	}

	private static function onSubmitArgument(MethodCall $call): ?Node\Expr
	{
		foreach ($call->getArgs() as $position => $arg) {
			if ($arg->name !== null ? $arg->name->toString() === 'onSubmit' : $position === 2) {
				return $arg->value;
			}
		}

		return null;
	}

	private function paramShapeForVariable(Variable $node, Scope $scope): ?FormShape
	{
		if (!is_string($node->name) || !$scope->isInClass() || $scope->getFunctionName() === null) {
			return null;
		}

		// Read while still narrowed: an intervening method call resets PHPStan's narrowing of
		// $scope->getFunctionName()/getClassReflection().
		$ownerFqcn = $scope->getClassReflection()->getName();
		$methodName = $scope->getFunctionName();

		$pair = $this->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null;
		}

		[, $enclosing] = $pair;

		$formType = new ObjectType(NetteForm::class);
		$containerType = new ObjectType(NetteContainer::class);

		foreach (array_values($enclosing->getParams()) as $paramIdx => $param) {
			if (!$param->var instanceof Variable || $param->var->name !== $node->name) {
				continue;
			}

			if ($param->type === null) {
				return null;
			}

			$paramTypeName = null;
			if ($param->type instanceof Name) {
				$paramTypeName = $scope->resolveName($param->type);
			} elseif ($param->type instanceof Node\NullableType && $param->type->type instanceof Name) {
				$paramTypeName = $scope->resolveName($param->type->type);
			}

			if ($paramTypeName === null) {
				return null;
			}

			$paramType = new ObjectType($paramTypeName);
			if (!$formType->isSuperTypeOf($paramType)->yes() && !$containerType->isSuperTypeOf($paramType)->yes()) {
				return null;
			}

			$answer = $this->handlerAnswer($ownerFqcn, $methodName, $paramIdx);

			return $answer->getShape();
		}

		return null;
	}

	/**
	 * The type of a bare handler-param variable narrowed to the registered form's constructed class, where that is
	 * strictly more specific than the declared parameter type and the variable still holds what the parameter was given.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return Type|null null when the variable is no Form/Container parameter, the class is unresolvable or no strict subtype, the variable may be rebound, and inside an anonymous function, whose parameters may shadow the method's
	 */
	public function handlerParamType(Variable $node, Scope $scope): ?Type
	{
		$name = $node->name;
		if (
			!is_string($name)
			|| $name === 'this'
			|| !$scope->isInClass()
			|| $scope->getFunctionName() === null
			|| $scope->isInAnonymousFunction()
			|| !$scope->hasVariableType($name)->yes()
		) {
			return null;
		}

		$current = $scope->getVariableType($name);
		if (!$this->containers->areNamedBy(TypeCombinator::removeNull($current))) {
			return null;
		}

		$ownerClass = $scope->getClassReflection()->getName();
		$function = $scope->getFunctionName();

		return $this->trackDependencies(
			$scope,
			function () use ($node, $name, $current, $ownerClass, $function, $scope): ?Type {
				$this->evictOnFileChange($scope->getFile());
				$class = $this->handlerParamClass($ownerClass, $function, $name, $current, $scope);
				if ($class === null || !ValuesOrigin::parameterAt($this, $node, $node, $scope)) {
					return null;
				}

				$narrowed = TypeCombinator::intersect($current, TypeCombinator::addNull(new ObjectType($class)));

				return $narrowed instanceof NeverType || $narrowed->equals($current) ? null : $narrowed;
			},
		);
	}

	private function handlerParamClass(
		string $ownerFqcn,
		string $methodName,
		string $name,
		Type $current,
		Scope $scope
	): ?string
	{
		$formType = new ObjectType(NetteForm::class);
		$containerType = new ObjectType(NetteContainer::class);
		$object = TypeCombinator::removeNull($current);
		if (!$formType->isSuperTypeOf($object)->yes() && !$containerType->isSuperTypeOf($object)->yes()) {
			return null;
		}

		$pair = $this->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null;
		}

		[, $enclosing] = $pair;

		foreach (array_values($enclosing->getParams()) as $paramIdx => $param) {
			if (!$param->var instanceof Variable || $param->var->name !== $name) {
				continue;
			}

			$paramTypeName = null;
			if ($param->type instanceof Name) {
				$paramTypeName = $scope->resolveName($param->type);
			} elseif ($param->type instanceof Node\NullableType && $param->type->type instanceof Name) {
				$paramTypeName = $scope->resolveName($param->type->type);
			}

			if ($paramTypeName === null) {
				return null;
			}

			$declaredType = new ObjectType($paramTypeName);
			if (
				!$formType->isSuperTypeOf($declaredType)->yes()
				&& !$containerType->isSuperTypeOf($declaredType)->yes()
			) {
				return null;
			}

			$answer = $this->handlerAnswer($ownerFqcn, $methodName, $paramIdx);
			$resolvedClass = self::tracedClassOf($answer->getShape());
			if ($resolvedClass === null) {
				return null;
			}

			$resolvedType = new ObjectType(ltrim($resolvedClass, '\\'));

			return $declaredType->isSuperTypeOf($resolvedType)->yes() && !$declaredType->equals($resolvedType)
				? ltrim($resolvedClass, '\\')
				: null;
		}

		return null;
	}

	/**
	 * The form a method of the class builds and returns (a wizard's step).
	 */
	private function stepShape(Type $receiverType, string $method): ?FormShape
	{
		$classes = $receiverType->getObjectClassNames();
		if (count($classes) !== 1) {
			return null;
		}

		$class = $classes[0];
		$answer = $this->answer(fn (): ShapeAnswer => $this->shapes->factoryMethod($class, $method));
		$shape = $answer->getShape();

		return $shape === null || ReturnShapeSupport::isClassNameUnresolved($shape->getClassName()) ? null : $shape;
	}

	/**
	 * The trace's form of a local at a read where the body created it and no container holds it.
	 */
	private function tracedLocalAt(string $class, string $method, string $variable, int $at): ?FormShape
	{
		$answer = $this->shapes->local($class, $method, $variable, $at);
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer->isCreated() ? $answer->getShape() : null;
	}

	/**
	 * The class of a traced form a read may take.
	 *
	 * @return string|null null where the trace does not know where the form comes from
	 */
	private static function tracedClassOf(?FormShape $traced): ?string
	{
		$class = $traced === null ? null : $traced->getClassName();

		return $traced === null
			|| $class === null
			|| in_array(UnknownReason::UNRESOLVED_ORIGIN, $traced->getUnknown()->getReasons(), true)
			? null
			: ltrim($class, '\\');
	}

	private function handlerAnswer(string $class, string $method, int $index): ShapeAnswer
	{
		return $this->answer(fn (): ShapeAnswer => $this->shapes->handlerParam($class, $method, $index));
	}

	/**
	 * The component the chain starts with, for a multiplier the child the chain reads from it: the chain then starts with
	 * the child's name.
	 *
	 * @param list<string> $chain
	 */
	private function componentAt(string $ownerFqcn, array &$chain): ?FormShape
	{
		$shape = $this->classComponentShape($ownerFqcn, $chain[0]);
		if (
			$shape === null
			|| $shape->getClassName() !== Multiplier::class
			|| !isset($chain[1])
			|| !ComponentPath::isValidSegment($chain[1])
		) {
			return $shape;
		}

		$path = $chain[0] . '-' . $chain[1];
		$chain = array_slice($chain, 1);

		return $this->answer(fn (): ShapeAnswer => $this->shapes->shapeOf($ownerFqcn, $path))->getShape();
	}

	private function classComponentShape(string $ownerFqcn, string $component): ?FormShape
	{
		if (!ComponentPath::isValidSegment($component)) {
			return null;
		}

		$shape = $this->answer(fn (): ShapeAnswer => $this->shapes->shapeOf($ownerFqcn, $component))->getShape();

		return $shape;
	}

}
