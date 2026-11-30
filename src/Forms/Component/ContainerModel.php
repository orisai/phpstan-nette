<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Application\UI\Component as UiComponent;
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
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use ReflectionMethod;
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

	private bool $enabled;

	private FormShapeCache $cache;

	private Parser $parser;

	private ControlAnnotationValueTypeReader $catalogReader;

	/** @var array<string, list<Class_>> */
	private array $fileClassesCache = [];

	/** @var array<int, array{m: ClassMethod, nodes: array<class-string<Node>, array<Node>>}> */
	private array $methodBodyNodeCache = [];

	private FormShapes $shapes;

	private OpenQuestions $questions;

	private ?string $currentFile = null;

	public function __construct(
		bool $enabled,
		Parser $parser,
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		FormShapes $shapes,
		OpenQuestions $questions
	)
	{
		$this->shapes = $shapes;
		$this->questions = $questions;
		$this->enabled = $enabled;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->catalogReader = $catalogReader;
	}

	// $methodBodyNodeCache is keyed by spl_object_id() of Class_/ClassMethod nodes owned by
	// $fileClassesCache. Each entry pins the method node itself ('m'), so a live entry's id
	// cannot be reused by another node; both caches are cleared together to bound memory to the
	// current file, not to avoid an id collision.
	private function evictOnFileChange(string $file): void
	{
		if ($this->currentFile === $file) {
			return;
		}

		$this->currentFile = $file;
		$this->fileClassesCache = [];
		$this->methodBodyNodeCache = [];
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

		$consts = $scope->getType($args[0]->value)->getConstantStrings();
		if (count($consts) === 1) {
			$segments = ComponentPath::split($consts[0]->getValue());
			$chain = array_merge([''], $segments);

			$type = $this->walk($formShape, $chain, $scope);

			return $type ?? $this->provenAbsent($formShape, $segments);
		}

		if ($consts !== []) {
			$named = $this->unionOfNamedChildren($formShape, $consts, $scope);
			if ($named !== null) {
				return $named;
			}
		}

		// A name that is not a constant is the component model's IComponent, answered before this model is asked
		// (ComponentModelAccessDynamicReturnTypeExtension::dynamicRead()).
		return null;
	}

	/**
	 * The one place this walk answers a name it can PROVE is not there, and it answers it by asking
	 * the projector rather than by re-deciding it: FormShapeProjector::offsetPath() mints an ErrorType
	 * exactly when its unknownLeaf() is reached on a CLOSED shape, which is exactly when
	 * FormShapeUnknownAccessRule reports orisai.nette.component.noSuchComponent for the same expression - same walk,
	 * same three channels, same closedness. Every other answer it can give is dropped here, because
	 * every other answer is one this walk already has its own better one for.
	 *
	 * PROVEN ABSENT is not UNRESOLVABLE, and the RECEIVER is what separates them. This runs only where
	 * the accessed expression's own type is already a FormShapeType, so the shape asked is a shape the
	 * analysis produced by watching a construction and the rule can read it off the very same node -
	 * one mistake, one report, and the ErrorType is what stops the second one, PHPStan's own carrier
	 * for a verdict already delivered. Everything that merely runs out of road keeps degrading to the
	 * wrapped class's own ArrayAccess and its IComponent: an open shape, an unusable inner shape, a
	 * factory the walk cannot follow, a classHop() that finds nothing.
	 *
	 * Deciding this down in walk()'s leaf arm instead - where it would also cover a bare receiver -
	 * was measured and is wrong. classComponentShape() answers with an EMPTY, CLOSED shape for any
	 * class that registers no createComponent factory, and that shape is a statement about the CLASS,
	 * never about the fields of a form instance; all 19 corpus sites that reached the leaf arm with a
	 * closed shape were of exactly that kind (a bare Nette\Application\UI\Form or ApplicationForm
	 * parameter, no channel populated). An ErrorType there is a confidently-wrong answer nothing
	 * reports beside it, since walk()'s single-segment arm hands back the bare class and leaves the
	 * rule no shape to read - it silently deleted 17 findings across 6 files, 12 of them on 5 files of
	 * the real app. The gate above admits none of them.
	 *
	 * @param non-empty-list<string> $segments
	 */
	private function provenAbsent(FormShape $formShape, array $segments): ?Type
	{
		$projected = FormShapeProjector::offsetPath($formShape, $segments);

		return $projected instanceof ErrorType ? $projected : null;
	}

	/**
	 * @param non-empty-list<ConstantStringType> $names
	 */
	private function unionOfNamedChildren(FormShape $formShape, array $names, Scope $scope): ?Type
	{
		$types = [];
		foreach ($names as $name) {
			$type = $this->walk($formShape, array_merge([''], ComponentPath::split($name->getValue())), $scope);
			if ($type === null) {
				return null;
			}

			$types[] = $type;
		}

		return TypeCombinator::union(...$types);
	}

	public function resolveImmediateChildren(Expr $receiver, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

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
		if (!$this->enabled) {
			return null;
		}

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

	// The union of the immediate children of a closed shape, null where one cannot be typed or the shape is open.
	// The immediate children of a closed shape, never where it has none.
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
	 * The union of every immediate child type for getComponents(). Returns null when any child
	 * cannot be typed (an untyped slot, a classless container, a replicator with no recorded
	 * class), so getComponents() keeps its declared type rather than a union
	 * too narrow to hold all children.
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
	 * Recursively collects every leaf control type; returns false when the set may be
	 * incomplete (an open shape, an unknown-typed slot, or an opaque non-structural child),
	 * so the caller falls back to the broad iterator rather than an unsound narrowing.
	 *
	 * @param list<Type> $types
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

	// The closed shapes behind an iterator-method receiver: resolved from the expression, or carried by a FormShapeType
	// or a union of them (a form held in a variable, containers getComponents() yielded and instanceof narrowed). One
	// open shape returns null, so the declared iterator type stands rather than an unsound narrowing.

	/**
	 * @return non-empty-list<FormShape>|null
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
		if (!$this->enabled) {
			return null;
		}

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

		$args = $methodCall->getArgs();
		$names = $args === [] ? [] : $scope->getType($args[0]->value)->getConstantStrings();
		if (count($names) > 1) {
			$named = [];
			foreach ($names as $name) {
				$type = $this->resolveStoreChain($methodCall->var, ComponentPath::split($name->getValue()), $scope);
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

	// A component of a receiver no local names (a property, a call's result) typed as one component holder class that is
	// no form: the class's answer for the component, as for `$this` in that class.

	/**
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

		$shape = $this->classComponentShape($classes[0]->getName(), $chain[0]);

		return $shape === null ? null : $this->walk($shape, $chain, $scope);
	}

	/**
	 * The component-access walk, shared by every root kind: it peels `getComponent('x')` /
	 * `offsetGet('x')` / `['x']` hops off the expression, unshifting each name onto $chain, and
	 * hands back whatever expression is left underneath — the ROOT, which it does not judge. Null
	 * means a HOP was unreadable (a `$form[]` push, an argumentless access call), which is a
	 * different answer from a root this or that caller does not recognise.
	 *
	 * @param list<string> $chain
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

				$consts = $scope->getType($cur->dim)->getConstantStrings();
				if (count($consts) === 1) {
					array_unshift($chain, ...ComponentPath::split($consts[0]->getValue()));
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
	 * The Variable-rooted specialisation of peel(), which is what every store-backed resolution
	 * below is written against. A root of any other kind is that caller's business, not this one's.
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
	 * @param list<string> $chain
	 */
	private function resolveForRoot(Variable $node, array $chain, Scope $scope): ?Type
	{
		if ($node->name === 'this') {
			if (!$scope->isInClass()) {
				return null;
			}

			$thisShape = $this->classComponentShape($scope->getClassReflection()->getName(), $chain[0]);

			return $thisShape === null ? null : $this->walk($thisShape, $chain, $scope);
		}

		$type = $scope->getType($node);
		if ($type instanceof FormShapeType) {
			return $this->walk($type->getFormShape(), array_merge([''], $chain), $scope);
		}

		if ($type instanceof FormReplicatorType) {
			if ($chain[0] === self::REPLICATOR_OFFSET_SENTINEL) {
				return $this->walk(
					$type->getRowType()->getFormShape(),
					array_merge([''], array_slice($chain, 1)),
					$scope,
				);
			}

			return in_array(self::REPLICATOR_OFFSET_SENTINEL, $chain, true) ? null : $type->pathType($chain);
		}

		// A component owner the variable holds, never a form: a form's components are its own shape, not a component of it.
		$isForm = (new ObjectType(NetteContainer::class))->isSuperTypeOf($type);
		$classes = $isForm->no() ? $type->getObjectClassNames() : [];
		$shape = count($classes) === 1 ? $this->classComponentShape($classes[0], $chain[0]) : null;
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

	// A local holding a container the trace knows, a container of a form the body built included (`$c =
	// $form->addContainer('c')`).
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

		$consts = $scope->getType($args[0]->value)->getConstantStrings();
		if (count($consts) === 1) {
			array_unshift($chain, ...ComponentPath::split($consts[0]->getValue()));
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
			return null;
		}

		$count = count($chain);
		if ($count === 1) {
			if ($chain[0] === self::REPLICATOR_OFFSET_SENTINEL) {
				return new ObjectType(IComponent::class);
			}

			// THE FORM LEVEL - the same question the $i >= $count arm below answers after a descent, so
			// the same answer, spelled the same way. It handed back the bare class unconditionally
			// before, which is why `{var $form = $control['form']}` - the receiver every template
			// writes - carried no shape at all: offset PRESENCE, the getValues() projection and
			// FormShapeUnknownAccessRule's report are all read off THIS node, so none of them was
			// reachable from a template however much the shape held. An absence was not reported once
			// here, it was not reported at all, while core reported every member access on the
			// IComponent that stood in for it.
			//
			// isUsableInnerShape() is what keeps the wrap honest, and it is not a formality: a shape
			// that is empty AND open recorded nothing, so wrapping it would turn "nothing was read"
			// into a positive claim about the form's fields - and about the names classHop() below
			// still resolves through createComponent<Name> factories, which a shape has no channel
			// for. TwoHopResolvesThroughDeclaredClasses.php and MPropertyFetchReturnResolves.php are
			// among the fixtures that break the moment the gate is dropped.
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
				// A NON-CONSTANT offset is a row whose index nothing can name, so the walk itself has to
				// swap $current for the inner row shape and carry on - only this arm can, because only it
				// keeps the recursion context and the classHop() reach the arms below need.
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

				// Every NAMED remainder is handed whole to the shared walk, which owns the row-vs-own-child
				// decision Nette makes at a replicator (a decimal name is a dynamically created row, e.g.
				// 'rep-0-x'; anything else is a control added straight onto addDynamic()'s return value,
				// e.g. 'rep-addNode'). Nette's Container::getComponent() splits a joined name on
				// IComponent::NameSeparator (ComponentPath::split()), so peel() delivers 'rep-addNode' here
				// already split. Without this arm the segment misses the container lookup below and
				// classHop() goes looking for a createComponentRep() that a replicator never has, leaving
				// the whole access at the bare IComponent the native stub answers. A name the shared walk
				// cannot prove degrades there to the wrapped class's own ArrayAccess answer; an ErrorType
				// means the wrapped class could not be reflected at all, which is not an answer - both fall
				// through to the arms below rather than being reported as a resolution. A sentinel further
				// down the chain is not a NAME at all, so the shared walk cannot read it and the whole
				// remainder is left to the arms below.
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

		// THE LEAF ARM, and the ONE way it deliberately answers differently from
		// FormShapeProjector::offset()/childType(). It was measured against the projector rather than
		// carried forward from a note, because they were silently different before, and silently
		// different is how three spellings of one lookup drifted apart in the first place.
		//
		// The QUESTION first, because the rest follows from it. This arm resolves a COMPONENT-TREE
		// lookup, and that lookup THROWS: Nette's Container::getComponent() raises for a name that is not
		// attached rather than returning anything (which is also why createComponentFallback() strips
		// NullType off this channel). So no name this arm may refuse - whatever it cannot resolve
		// degrades, through classHop() below and then to null and the wrapped class's own
		// ArrayAccess<string, IComponent>, and this arm still never yields an ErrorType itself. What it
		// no longer means is that the CHANNEL never answers an absence: when the accessed expression's
		// own receiver is a FormShapeType, resolveFromFormShapeReceiver() takes this arm's null and asks
		// provenAbsent() - the projector's own ErrorType, for the shape the rule reads off that same
		// node, so one mistake gets one report either way. Its docblock has the reason that gate is on
		// the receiver and not down here.
		//
		// WHICH answer an expression gets is not a property of the expression. The projector is gated on
		// the FILE: FormAccessExpressionTypeResolver::getType() bails on
		// !hasAnyTrackedForm($scope->getFile()), so `$form['x']` on a tracked local form variable is the
		// projector's answer inside a file that BUILDS a form and this arm's answer everywhere else -
		// every .latte (50 distinct templates reach this arm in the current corpus) and every PHP file
		// that only consumes a form. Inside a builder file BOTH are live at once and the ROOT decides:
		// measured on MUnionContainerBranchesResolves.php, `$form['bag']` in the builder resolves through
		// the projector to `TextInput` while `$this['form']['bag']` in the same class stays on this arm
		// and keeps the union. Two owners for one runtime lookup is why each divergence below has to be a
		// decision.
		//
		// classHop() below is an entire resolution channel the projector does not have: a name no channel
		// of the shape holds is looked up as a createComponent<Name>() factory and the walk continues
		// into its result. 23 distinct sites in the current corpus resolve through it and through
		// nothing else - every `$this['xxxForm']`/`$this['grid']` in a presenter, grid or control - and
		// the projector's answer for those same names is unknownLeaf()'s mixed or ErrorType.
		//
		// NO LONGER a divergence, and both are worth naming because each was one:
		//
		// 1. CHANNEL ORDER, including the union. The four outcomes below - union the container and slot
		//    channels when both name the leaf, otherwise the one that does, otherwise the degrade for a
		//    channel that holds the name but can name no class - are offset()'s outcomes too, in this
		//    order. Two branches can fill one name with a container in one and a control in the other and
		//    either can be the component actually attached, so collapsing to one channel drops a real
		//    possibility; the projector used to take the slot channel first and return from it, folding
		//    MUnionContainerBranchesResolves.php's `TextInput|FormContainer{inner: string}` to
		//    `TextInput` and letting an OPAQUE slot shadow a container beside it. No corpus site names
		//    one child in both channels, so the fixtures are the only thing holding this -
		//    MUnionContainerBranchesResolves.php on this channel, CollidingChannelsOffset.php on the
		//    other, measured head-to-head as equal on every collision either can express. The REPLICATOR
		//    channel is a member of neither union: this arm reaches its replicator branch only below,
		//    through a componentTypes entry, and offset() keeps it a fall-through for the same reason.
		//
		// 2. isUsableInnerShape(). It is one predicate now, living beside the carriers it gates
		//    (FormShapeProjector::isUsableInnerShape()), and both channels ask it of the same shapes -
		//    this arm before wrapping a container or a replicator leaf, offset() before building the
		//    same two carriers for the same shape one hop earlier. It used to be private here and absent
		//    there, so an unresolvable multiplier/replicator was `IComponent` through this arm and
		//    `FormContainer{}`/`array<int, FormContainer{}>` through the projector for one expression;
		//    ReplicatorNonEnumerableStaysIComponent.php and ReplicatorUntypedParamStaysIComponent.php now hold that
		//    answer on whichever channel replies.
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
			return $slotType;
		}

		$replicatorsAtLeaf = $current->getReplicators();
		$componentTypes = $current->getComponentTypes();
		if (isset($componentTypes[$leaf])) {
			if (isset($replicatorsAtLeaf[$leaf])) {
				$inner = $replicatorsAtLeaf[$leaf]->getInner();
				if (FormShapeProjector::isRowShape($inner)) {
					// The leaf IS the replicator, not one of its rows. FormShapeType would pair the
					// replicator's own class with the INNER ROW's shape, losing getContainers()/
					// createOne() - ReplicatorMethodReturnTypeExtension matches on the replicator's OWN
					// class, not the row's. FormReplicatorType wraps that own class instead - built by
					// FormShapeProjector::replicatorType(), the one place that recipe lives, so this arm
					// decides only WHETHER a replicator type is warranted here (a usable or an open row
					// shape, isRowShape(), and a known component class) and never HOW one is put together - so those
					// methods resolve; hasOffsetValueType() answers Yes for an integer offset (closing
					// the int-offset offsetAccess.notFound gap for THIS shape) and for a constant STRING
					// offset matching one of the replicator's OWN children (e.g. an "addNode" submit
					// button added on the addDynamic() return value); getOffsetValueType() resolves such
					// a child to its own type instead of the row. Any other constant string stays
					// delegated to the wrapped class (Maybe - silent, never reported; never No, per
					// FormReplicatorType::hasOffsetValueType()'s own docblock) - the wrapped-class
					// fallback documented in docs/forms-static-analysis.md still applies wherever a
					// container never reaches a FormReplicatorType at all (e.g. a plain, untracked
					// container). A non-string, non-integer offset (null/bool/float) is left entirely to
					// the wrapped class too, with no never-No guarantee - only the string/int cases above
					// are proven. The descending path above never hits this: $current has already swapped
					// to the inner shape through REPLICATOR_OFFSET_SENTINEL.
					//
					// The projector declines a replicator whose own or ROW class it cannot name, rather
					// than wrapping a placeholder class - a stricter cut of the same call this gate
					// already makes, so it cannot fire behind isRowShape(). Falling through to
					// the componentTypes answer below is the degrade either way.
					$replicatorType = FormShapeProjector::replicatorType($current, $leaf, $replicatorsAtLeaf[$leaf]);
					if ($replicatorType !== null) {
						return $replicatorType;
					}
				}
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

		// A segment Nette\ComponentModel\Container::addComponent() could never have registered names no
		// component, so no createComponent<Name> can answer for it - and ucfirst('') is '', which finds
		// Container::createComponent() ITSELF and resolves a joined name like 'outer-' to that method's
		// shape. The int-offset sentinel is not a name either and is excluded by the same check.
		if (!ComponentPath::isValidSegment($segment)) {
			return null;
		}

		// A component host is a forms container or any UI component (presenters, controls, and
		// form-building controls — which are all Nette\Application\UI\Component descendants).
		$class = new ObjectType($current->getClassName());
		$isComponentHost = (new ObjectType(NetteContainer::class))->isSuperTypeOf($class)->yes()
		|| (new ObjectType(UiComponent::class))->isSuperTypeOf($class)->yes();
		if (!$isComponentHost) {
			return null;
		}

		$hopShape = $this->classComponentShape($current->getClassName(), $segment);
		if ($hopShape === null) {
			return null;
		}

		return $this->walk($hopShape, array_merge([$segment], $rest), $scope, true, $ctx);
	}

	private function replicatorInnerShape(FormShape $current, string $name, RecursionCtx $ctx): ?FormShape
	{
		$replicators = $current->getReplicators();
		if (!isset($replicators[$name])) {
			return null;
		}

		$inner = $replicators[$name]->getInner();
		$className = $inner->getClassName();
		if ($className === null) {
			return null;
		}

		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf(
			new ObjectType(ltrim($className, '\\')),
		)->yes()
		) {
			return null;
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
	 * The form `$button->getForm()` returns inside a button-event handler: a closure registered as
	 * `<chain off the form>->onClick[] = function (SubmitButton $button) {…}`, or a method registered
	 * as `[$this, 'method']` there. The button is the handler's first parameter, as Nette passes it.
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
			$this->questions->leave();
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
	 * The on* event a closure parameter belongs to (e.g. 'onSuccess'), or null when
	 * the variable is not a parameter of an on*-assigned closure. Lets callers narrow
	 * required fields only in validated contexts (onSuccess).
	 */
	public function eventCallbackName(Variable $node, Scope $scope): ?string
	{
		$this->evictOnFileChange($scope->getFile());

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
	 * Whether $expr sits lexically inside an onSuccess callback — i.e. the form is
	 * valid there, so getValues() should project the filled shape.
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
	 * Whether the enclosing method is registered as an onSuccess handler — `$x->onSuccess[]
	 * = [$this, 'method']` or `$this->method(...)` — so its form parameter is validated and
	 * getValues() there projects the filled shape, just as inside an onSuccess closure.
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
	 * `$button->onClick[] = ...`): the closure enclosing it, or else the enclosing method's registrations. Null outside
	 * an event handler.
	 *
	 * @return list<array{string, Expr}>|null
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

	// The closure or arrow function enclosing $at, or else the enclosing method.

	/**
	 * @return array<Node\Stmt>
	 */
	public function fileStatements(Scope $scope): array
	{
		return $this->parser->parseFile($scope->getFile());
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
			foreach ((new NodeFinder())->findInstanceOf($registering->stmts ?? [], Assign::class) as $assign) {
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

	// `[$this, 'method']`, `$this->method(...)`, and with the class given: `[self::class, 'method']`,
	// `'Class::method'`, `self::method(...)`.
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

		// A bare form variable inside an onSuccess handler — the closure's typed form
		// parameter, a use()/arrow capture, or the form parameter of a method handler.
		// Each resolves to the registration form's stored (scope-correct) shape.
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

		// The property slot is a root kind of its own rather than an extension of unwind()'s: unwind
		// answers "which VARIABLE does this chain hang off", the contract every store-backed
		// resolution below is written against, and a property root answers a different question with
		// a different owner. Peeling is what the two share, so peeling is what was extracted — the
		// chain underneath ($this->form['sub']['deep']) is walked by the very same loop either way.
		if ($root instanceof PropertyFetch) {
			$propertyShape = $this->propertyRootShape($root, $scope);

			return $propertyShape === null ? null : $this->descendShape($propertyShape, $chain, 0);
		}

		if (!$root instanceof Variable || $chain === [] || $root->name !== 'this' || !$scope->isInClass()) {
			return null;
		}

		$shape = $this->classComponentShape(
			$scope->getClassReflection()->getName(),
			$chain[0],
		);
		if ($shape === null) {
			return null;
		}

		return $this->descendShape($shape, $chain, 1);
	}

	/**
	 * `$this->prop` as a form root — the property-slot sibling of the class-component root above.
	 * The shape it returns is the property's OWN, so a chain hanging off it descends from index 0
	 * rather than from 1: nothing has been consumed to obtain it.
	 *
	 * Two deliberate refusals:
	 *
	 * - a receiver other than `$this` ($other->form) resolves to NOTHING in v1. Its owner would have
	 *   to come from the receiver's type, and every write through every other holder of that object
	 *   sits outside the per-class fold — the question the property's own visibility answers here,
	 *   asked again about a receiver. Half-answering it is how a false close is born.
	 * - a receiver whose type is not a Nette container never reaches the resolver. That gate is
	 *   COST, not correctness: classPropertyFormShape enumerates and locates every method of the
	 *   owning class before it can report a miss, and `$this->logger` / `$this->translator` and
	 *   their kind outnumber form-held properties by orders of magnitude in any real file.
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
	 * Sole source of a property-held form's shape, mirroring classComponentShape: the index twin
	 * computes on demand, wrapped in loadInterprocedural so the store entry survives as a
	 * demand-side cache with the generator's file reads recorded as its dependencies. There is no
	 * vendor fallback here — a property in vendor code is nothing this channel models.
	 */
	private function classPropertyShape(string $ownerFqcn, string $property): ?FormShape
	{
		$answer = $this->answer(fn (): ShapeAnswer => $this->shapes->property($ownerFqcn, $property));

		return $answer->getShape();
	}

	/**
	 * The full shape for any component expression, for introspection (dumpComponent):
	 * a form/container resolves to its own shape; a non-Container UI component that declares
	 * createComponentXxx factories resolves to a synthetic parent whose children are those
	 * sub-components' shapes; anything else stays unresolved (rendered opaquely by the rule).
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
					// Every entry here is a class-name COMPANION to the $containers entry written one
					// line up, so this axis is never the one that answers for it (ShapePath::
					// hasDefiniteChild() reaches the containers arm first and returns there). It is
					// recorded anyway, at the certainty the container itself gets - a createComponent<X>
					// factory is a declared method, so Nette creates the child on first access and it
					// cannot be conditionally absent - because the alternative is an entry whose
					// presence is unrecorded, which is exactly the state this axis exists to remove.
					$componentTypePresence[$childName] = Certainty::HAPPENS;
				}
			}
		}

		if ($containers === []) {
			return null;
		}

		$objectClassNames = $componentType->getObjectClassNames();

		return new FormShape(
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
		);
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
	 * getValues() on a @form-wizard component (the contributte/forms-wizard pattern):
	 * a constant array keyed by step number, each entry the corresponding step form's
	 * getValues type. Steps may be skipped at runtime (the wizard's startup() can skip
	 * them), so every entry is optional. Returns null when the receiver is not a wizard,
	 * letting the native return type stand.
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
	 * The per-step form shapes of a wizard, keyed by ascending step number, for
	 * introspection (dumpComponent). A step whose form cannot be shaped maps to
	 * null (rendered open). Returns null when the receiver is not a wizard.
	 *
	 * @return array<int, FormShape|null>|null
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
	 * Discover createStep1, createStep2, … ascending until the next is absent, each
	 * resolved to its form shape (null when unresolvable) via the same per-method
	 * resolution that shapes createComponentXxx.
	 *
	 * @return array<int, FormShape|null>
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

		$mapped = $shape->getMappedType();

		return $mapped !== null
			? new ObjectType($mapped)
			: FormValuesProjector::projectObject($shape, ArrayHash::class);
	}

	/**
	 * Value type of a single control access ($container[key]) — i.e. the type of
	 * $container[key]->getValue(), which equals the corresponding member of
	 * $container->getValues().
	 */
	public function resolveControlValueType(Expr $controlAccess, Scope $scope): ?Type
	{
		$this->evictOnFileChange($scope->getFile());

		[$parent, $key] = $this->splitContainerOffset($controlAccess, $scope);
		if ($parent === null || $key === null) {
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
			$consts = $scope->getType($expr->dim)->getConstantStrings();
			if (count($consts) === 1) {
				return [$expr->var, $consts[0]->getValue()];
			}
		}

		if ($expr instanceof MethodCall && $this->isComponentAccessCall($expr)) {
			$args = $expr->getArgs();
			if (count($args) === 1) {
				$consts = $scope->getType($args[0]->value)->getConstantStrings();
				if (count($consts) === 1) {
					return [$expr->var, $consts[0]->getValue()];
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
			return null;
		}

		$name = $scope->getClassReflection()->getName();
		foreach ($this->fileClasses($scope->getFile()) as $class) {
			if (isset($class->namespacedName) && $class->namespacedName->toString() === $name) {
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
			return null;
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
		$ownerNode = $this->ownerClassNode($scope);
		if ($ownerNode === null) {
			return null;
		}

		$enclosing = $this->enclosingMethod($ownerNode, $scope);
		if ($enclosing === null) {
			return null;
		}

		return [$ownerNode, $enclosing];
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

		// Walking the form-building method types the calls inside this closure, whose receiver is the
		// parameter being resolved - without the guard the resolution re-enters itself without end.
		$guardKey = "\0guard\0event\0" . $scope->getFile() . ':' . $capturingClosure->getStartFilePos();
		if ($this->questions->guard($guardKey)) {
			return null;
		}

		$this->questions->enterGuard($guardKey);
		try {
			return $this->eventAssignFormShape($assign, $enclosing, $scope);
		} finally {
			$this->questions->leave();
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
		$stmts = $method->getStmts() ?? [];
		$innerIds = ClosureScope::innerNodeIds($stmts);
		foreach ((new NodeFinder())->findInstanceOf($stmts, Return_::class) as $return) {
			if (
				!isset($innerIds[spl_object_id($return)])
				&& $return->expr instanceof Variable
				&& $return->expr->name === $name
			) {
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

		$receiverType = $scope->getType($assign[0]);
		if ($receiverType instanceof FormShapeType) {
			return $receiverType->getFormShape();
		}

		if ($assign[0] instanceof ArrayDimFetch && $assign[0]->dim !== null) {
			$componentNames = $scope->getType($assign[0]->dim)->getConstantStrings();
			if (count($componentNames) === 1) {
				$ownerClasses = $this->resolveReceiverClasses($assign[0]->var, $enclosing, $scope);
				if (count($ownerClasses) === 1) {
					$shape = $this->classComponentShape($ownerClasses[0], $componentNames[0]->getValue());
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
		$classes = $scope->getType($receiver)->getObjectClassNames();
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

			$rhsClasses = $scope->getType($assign->expr)->getObjectClassNames();
			if ($rhsClasses !== []) {
				return $rhsClasses;
			}
		}

		return [];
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
		return self::$addSubmitTakesAHandler ??= (new ReflectionMethod(NetteContainer::class, 'addSubmit'))
			->getNumberOfParameters() >= 3;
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
	 * The registered form's constructed class for a bare handler-param variable, when it is strictly
	 * more specific than the DECLARED param type — so a reader can narrow `$form` (declared base
	 * Nette\…\Form) to the class it is actually registered with (ApplicationForm). Resolved scope-free
	 * and walk-free (resolveMethodParamClass), so typing the variable never recurses into the offset
	 * walk it enables. Null when the variable is not a Form/Container param, the registered class is
	 * unresolvable, or it equals / is not a subtype of the declared type — the declared type then
	 * stands unchanged, never overridden by an unrelated or coarser answer. Also null inside an
	 * anonymous function: the match below is by NAME against the enclosing METHOD's params, and a
	 * closure param/variable shadowing that name would otherwise be misattributed to it.
	 */
	public function paramClassForVariable(Variable $node, Scope $scope): ?string
	{
		$this->evictOnFileChange($scope->getFile());

		if (
			!is_string($node->name)
			|| $node->name === 'this'
			|| !$scope->isInClass()
			|| $scope->getFunctionName() === null
			|| $scope->isInAnonymousFunction()
		) {
			return null;
		}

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

			// Narrow only to a STRICT subtype of the declared param class: equal keeps the declared render,
			// and a resolved class that is not a subtype (never-a-subtype / unrelated) must never override
			// the declared type.
			return $declaredType->isSuperTypeOf($resolvedType)->yes() && !$declaredType->equals($resolvedType)
				? ltrim($resolvedClass, '\\')
				: null;
		}

		return null;
	}

	// The form a method of the class builds and returns (a wizard's step).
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

	// The trace's form of a local at a read where the body created it and no container holds it.
	private function tracedLocalAt(string $class, string $method, string $variable, int $at): ?FormShape
	{
		$answer = $this->shapes->local($class, $method, $variable, $at);
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer->isCreated() ? $answer->getShape() : null;
	}

	// The class of a traced form a read may take, null where the trace does not know where the form comes from.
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

	private function classComponentShape(string $ownerFqcn, string $component): ?FormShape
	{
		if (!ComponentPath::isValidSegment($component)) {
			return null;
		}

		$shape = $this->answer(fn (): ShapeAnswer => $this->shapes->shapeOf($ownerFqcn, $component))->getShape();

		return $shape;
	}

}
