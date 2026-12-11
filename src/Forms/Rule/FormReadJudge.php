<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\ValuesOrigin;
use OriPhpstan\Nette\Forms\Rule\Effects\ScopedBodies;
use OriPhpstan\Nette\Forms\Shape\ComponentPathWalk;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesObjectShapeType;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Hierarchy\Finality;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_string;
use function substr;

// The one decision on a read of a form child by name, asked by FormShapeUnknownAccessRule for its findings and by
// FormAccessExpressionTypeResolver for the read's type.
final class FormReadJudge
{

	private const TRACKER_NAME = '_form_';

	private ContainerModel $model;

	private ReflectionProvider $reflectionProvider;

	private ChildExistence $existence;

	private FormShapes $shapes;

	private ExistenceCheckHop $hop;

	private ScopedBodies $scoped;

	private ?Finality $finality;

	private ObjectType $container;

	public function __construct(
		ContainerModel $model,
		ReflectionProvider $reflectionProvider,
		ChildExistence $existence,
		FormShapes $shapes,
		ScopedBodies $scoped,
		?Finality $finality = null
	)
	{
		$this->finality = $finality;
		$this->scoped = $scoped;
		$this->model = $model;
		$this->reflectionProvider = $reflectionProvider;
		$this->existence = $existence;
		$this->shapes = $shapes;
		$this->hop = new ExistenceCheckHop($reflectionProvider);
		$this->container = new ObjectType(NetteContainer::class);
	}

	// A hop of an existence check FormExistenceCheckConstantRule reports as never held.

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	public function judgeCheckedHop(ArrayDimFetch $node, Scope $scope): bool
	{
		return $this->hop->neverHeld($node, $scope);
	}

	public function judge(Expr $node, Scope $scope): FormReadVerdict
	{
		if ($node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true) {
			return FormReadVerdict::none();
		}

		if ($node instanceof PropertyFetch) {
			return $this->processPropertyFetch($node, $scope);
		}

		if ($node instanceof ArrayDimFetch) {
			return $this->processArrayDimFetch($node, $scope);
		}

		if ($node instanceof MethodCall) {
			return $this->processMethodCall($node, $scope);
		}

		return FormReadVerdict::none();
	}

	// `getComponent($name, false)` of a name the throwing read of which is certainly missing: it returns null.
	public function judgeLookup(MethodCall $node, Scope $scope): FormReadVerdict
	{
		return $node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true
			? FormReadVerdict::none()
			: $this->processMethodCall($node, $scope, true);
	}

	/**
	 * getComponent($name) and offsetGet($name) are the throwing access — equivalent to
	 * $form[$name] (Nette\ComponentModel\ArrayAccess::offsetGet delegates to getComponent),
	 * so a statically-absent name is reported the same way. getComponent($name, false) is the
	 * no-throw existence check (returns null) and is left alone, like isset($form[$name]).
	 */
	private function processMethodCall(MethodCall $node, Scope $scope, bool $lookup = false): FormReadVerdict
	{
		if (!$node->name instanceof Identifier || !self::readsChildByName($node)) {
			return FormReadVerdict::none();
		}

		$method = $node->name->toString();

		if ($node->isPartialFunctionApplication()) {
			return FormReadVerdict::none();
		}

		$args = $node->getArgs();
		if (!isset($args[0])) {
			return FormReadVerdict::none();
		}

		if ($method === 'getComponent') {
			$throwArg = $args[1]->value ?? null;
			if (
				$lookup
					? $throwArg === null || !$scope->getType($throwArg)->isFalse()->yes()
					: $throwArg !== null && !$scope->getType($throwArg)->isTrue()->yes()
			) {
				return FormReadVerdict::none();
			}
		} elseif ($lookup) {
			return FormReadVerdict::none();
		}

		$base = $scope->getType($node->var);

		$strings = $scope->getType($args[0]->value)->getConstantStrings();
		if (
			count($strings) !== 1
			|| !$this->mayHoldNamedChildren($base)
			|| (!$lookup && $this->guarded($node->var, $args[0]->value, $node, $scope))
		) {
			return FormReadVerdict::none();
		}

		if ($base instanceof FormReplicatorType) {
			$name = $strings[0]->getValue();

			return $this->classifyReplicatorPath(
				$base->getOwnFormShape(),
				ComponentPath::split($name),
				$node,
				$name,
				$scope,
			);
		}

		$shape = $this->componentShape($node->var, $node, $base, $scope);

		return $shape === null ? FormReadVerdict::none() : $this->classify(
			$shape,
			$strings[0]->getValue(),
			$node,
			false,
			$scope,
			null,
			$this->instances($node->var, $node, $base, $scope),
		);
	}

	// The only method calls judge() and judgeLookup() decide: any other call is no read of a child.
	public static function readsChildByName(MethodCall $node): bool
	{
		return $node->name instanceof Identifier
			&& in_array($node->name->toString(), ['getComponent', 'offsetGet'], true);
	}

	// The receivers a read is judged on, a replicator or one resolvedShape() can give a shape: any other read is none.
	private function mayHoldNamedChildren(Type $base): bool
	{
		return $base instanceof FormReplicatorType
			|| $base instanceof FormShapeType
			|| $this->container->isSuperTypeOf($base)->yes();
	}

	// The shape of a form or container read by name: its carrier, or the shape the analysis resolves for a receiver
	// typed by its class alone — an event handler's parameter, a component read in another method.
	private function componentShape(Expr $receiver, Expr $read, Type $base, Scope $scope): ?FormShape
	{
		$shape = $this->resolvedShape($receiver, $read, $base, $scope);

		return $shape !== null && $this->capturedByClosure($receiver, $read, $scope)
			? $shape->withUnknownReason(UnknownReason::DEFERRED_READ)
			: $shape;
	}

	private function resolvedShape(Expr $receiver, Expr $read, Type $base, Scope $scope): ?FormShape
	{
		if ($base instanceof FormShapeType) {
			return $base->getFormShape();
		}

		if (!$this->container->isSuperTypeOf($base)->yes()) {
			return null;
		}

		$shape = $this->model->resolveFormShapeFromExpression($receiver, $scope);
		if ($shape !== null || !$receiver instanceof Variable || !is_string($receiver->name)) {
			return $shape;
		}

		$assign = ValuesOrigin::lastAssignBefore($this->model, $receiver, $read, $scope);

		return $assign === null ? null : $this->model->resolveFormShapeFromExpression($assign->expr, $scope);
	}

	private function capturedByClosure(Expr $receiver, Expr $read, Scope $scope): bool
	{
		if (!$receiver instanceof Variable || !is_string($receiver->name) || $receiver->name === 'this') {
			return false;
		}

		$function = $this->model->enclosingFunctionAt($read, $scope);
		if ($function instanceof Closure) {
			foreach ($function->uses as $use) {
				if ($use->var->name === $receiver->name) {
					return true;
				}
			}

			return false;
		}

		if (!$function instanceof ArrowFunction) {
			return false;
		}

		foreach ($function->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $receiver->name) {
				return false;
			}
		}

		return true;
	}

	private function processPropertyFetch(PropertyFetch $node, Scope $scope): FormReadVerdict
	{
		if (!$node->name instanceof Identifier) {
			return FormReadVerdict::none();
		}

		$base = $scope->getType($node->var);
		if (!$base instanceof FormValuesObjectShapeType) {
			return FormReadVerdict::none();
		}

		return $this->classify($base->getFormShape(), $node->name->toString(), $node, true, $scope);
	}

	private function processArrayDimFetch(ArrayDimFetch $node, Scope $scope): FormReadVerdict
	{
		// A write (`$form['x'] = $control`, `unset($form['x'])`) adds or removes the child, it reads nothing. isset() of
		// the same access around it, or before it with an early return, proved it there, also of the read a variable is
		// an alias of.
		if (
			$node->dim === null
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
		) {
			return FormReadVerdict::none();
		}

		$base = $scope->getType($node->var);

		$strings = $scope->getType($node->dim)->getConstantStrings();
		if (
			count($strings) !== 1
			|| (!$base instanceof FormValuesObjectShapeType && !$this->mayHoldNamedChildren($base))
			|| $this->guarded($node->var, $node->dim, $node, $scope)
		) {
			return FormReadVerdict::none();
		}

		$name = $strings[0]->getValue();

		if ($base instanceof FormReplicatorType) {
			return $this->classifyReplicatorPath(
				$base->getOwnFormShape(),
				ComponentPath::split($name),
				$node,
				$name,
				$scope,
			);
		}

		if ($base instanceof FormValuesObjectShapeType) {
			return $this->classify($base->getFormShape(), $name, $node, true, $scope);
		}

		$shape = $this->componentShape($node->var, $node, $base, $scope);

		return $shape === null ? FormReadVerdict::none() : $this->classify(
			$shape,
			$name,
			$node,
			false,
			$scope,
			null,
			$this->instances($node->var, $node, $base, $scope),
		);
	}

	/**
	 * The component-side entry point splits the name and hands it to the shared ShapePath walk;
	 * the $values side never does, because $values is a data hash rather than a component tree and a
	 * '-' in a field name means nothing there.
	 *
	 * Nette's Container::getComponent() splits a name on IComponent::NameSeparator and descends
	 * recursively as long as each segment is itself a container (vendor/nette/component-model/src/
	 * ComponentModel/Container.php:116), so $form['filter']['rep-addNode'] is the SAME lookup as
	 * $form['filter']['rep']['addNode'] at runtime - a literal, single-segment check on the joined
	 * name would never match and always report noSuchComponent.
	 *
	 * @param string|null $displayName the name to put in the reported message, when it differs from
	 * $name (the lookup key) - a separator path reports the FULL name the user wrote (e.g.
	 * 'rep-addNode'), not just the segment the lookup actually failed on
	 * @param non-empty-list<array{string, string, non-empty-list<string>, bool}>|null $instance
	 */
	private function classify(
		FormShape $shape,
		string $name,
		Expr $node,
		bool $isValues,
		Scope $scope,
		?string $displayName = null,
		?array $instance = null
	): FormReadVerdict
	{
		$displayName ??= $name;

		if ($isValues) {
			return $this->classifyLeaf($shape, $name, $node, true, $displayName, $scope);
		}

		$segments = ComponentPath::split($name);

		return $this->classifyPath(
			$shape,
			$segments,
			$node,
			$displayName,
			$scope,
			count($segments) === 1 ? $instance : null,
		);
	}

	/**
	 * One name looked up in one shape, with no path semantics left in it.
	 *
	 * @param non-empty-list<array{string, string, non-empty-list<string>, bool}>|null $instance
	 */
	private function classifyLeaf(
		FormShape $shape,
		string $name,
		Expr $node,
		bool $isValues,
		string $displayName,
		Scope $scope,
		?array $instance = null
	): FormReadVerdict
	{
		$slots = $shape->getSlots();
		// A read inside a try catching what a missing component throws handles a possibly missing one.
		$caught = !$isValues && ExistenceGuard::caught($node, $scope, $this->reflectionProvider);
		if (!$isValues && $instance !== null && $shape->isOutside($name)) {
			return FormReadVerdict::pending($instance, $name, $caught, Certainty::MAYBE);
		}

		if (
			!$isValues
			&& self::presence($shape, $name) === Certainty::MAYBE
			&& !$this->addedBefore($node, $name, $displayName, $scope)
		) {
			return $caught ? FormReadVerdict::none() : FormReadVerdict::possible(
				RuleErrorBuilder::message("Form component '" . $displayName . "' may not exist.")
					->identifier('orisai.nette.component.possiblyNoSuchComponent')
					->tip(
						'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.',
					)
					->line($node->getStartLine())
					->build(),
			);
		}

		if (isset($slots[$name])) {
			if (!$slots[$name]->isTypeOpaque()) {
				return FormReadVerdict::none();
			}

			$reasons = $this->reasons($shape);

			return FormReadVerdict::possible(
				RuleErrorBuilder::message("Form value '" . $displayName . "' has an unknown type.")
					->identifier('orisai.nette.forms.partiallyUnknown')
					->tip($reasons === ''
						? 'The component written under this name is of a class the analysis does not know.'
						: 'Form shape opened by: ' . $reasons)
					->line($node->getStartLine())
					->build(),
			);
		}

		// A value read of a name the shape lacks is a missing value, FormValueReadRule's. A form constructed with a name
		// holds Nette's tracker, which no shape lists.
		if (
			$isValues
			|| $name === self::TRACKER_NAME
			|| isset($shape->getContainers()[$name])
			|| isset($shape->getReplicators()[$name])
		) {
			return FormReadVerdict::none();
		}

		// A control that contributes no VALUE still EXISTS as a component. addSubmit(), addImageButton(),
		// addImage() and addReCaptcha() (given a literal name) are examples that resolve to
		// KIND_OMITTED - so does any CUSTOM add* returning a SubmitButton/ImageButton subclass (see
		// NetteEffectiveControlValueTypeResolver::resolveControlType()) - which the shape records
		// into componentTypes and deliberately never into slots - "omitted" names the value side, not
		// the component side. Without this clause every one of those reads as a non-existent component;
		// it surfaced on Kdyby Replicator's removeNode/<name>-addNode buttons only because replicator
		// templates reference those constantly.
		if (isset($shape->getComponentTypes()[$name])) {
			return FormReadVerdict::none();
		}

		// A shape open because components are added dynamically, or because fields were lost, may hold the name: an
		// explicit read of it is possibly missing (design ruling of 2026-11-23).
		// An add that certainly ran before the read in the read's own code proves the name whatever the shape held before
		// it, a shape the form had when the method was called, say.
		if ($this->addedBefore($node, $name, $displayName, $scope)) {
			return FormReadVerdict::none();
		}

		if ($instance !== null && self::openOnlyOutside($shape)) {
			return FormReadVerdict::pending($instance, $name, $caught, Certainty::NEVER);
		}

		if ($instance === null && $shape->getOutsideNames() !== []) {
			$shape = $shape->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED);
		}

		if ($shape->getUnknown()->hasUnknown() || $shape->getUnknown()->hasNameUnknown()) {
			return $caught ? FormReadVerdict::none() : FormReadVerdict::possible(
				RuleErrorBuilder::message("Form component '" . $displayName . "' may not exist.")
					->identifier('orisai.nette.component.possiblyNoSuchComponent')
					->tip(
						'The form shape is open. Form shape opened by: ' . $this->reasons($shape)
						. '. Check it with isset() or getComponent($name, false) first.',
					)
					->line($node->getStartLine())
					->build(),
			);
		}

		return FormReadVerdict::certain(
			RuleErrorBuilder::message("Form component '" . $displayName . "' does not exist.")
				->identifier('orisai.nette.component.noSuchComponent')
				->line($node->getStartLine())
				->build(),
		);
	}

	/**
	 * Maps the shared ShapePath walk onto this rule's ABSENCE question. The walk itself is the
	 * same one FormShapeProjector::offsetPath() asks for a TYPE and FormShapeType asks about
	 * DEFINITE existence; only the mapping below is this rule's.
	 *
	 * The two arms that REPORT are the two the walk proves:
	 *
	 * - OUTCOME_MISSING - an intermediate segment in no channel of its container at all. Nette
	 *   throws "Component with name 'x' does not exist" there, and a closed shape proves it, so this
	 *   is classified exactly like a missing leaf (openness and the lost-field reasons still gate
	 *   it). Returning [] here instead was a detection loss: $form['nope-x'] on a closed shape
	 *   reported nothing while $form['nope'] reported, for the one lookup Nette performs identically.
	 * - OUTCOME_INVALID_NAME - a segment Container::addComponent() could never have registered, so
	 *   getComponent() throws whatever the container holds. Unlike every other arm this does not
	 *   depend on the shape being closed.
	 *
	 * OUTCOME_NOT_CONTAINER degrades, per this rule's OPEN discipline: the shape carries no
	 * reflection to prove a control class is not itself an IContainer.
	 *
	 * @param non-empty-list<string> $segments
	 * @param non-empty-list<array{string, string, non-empty-list<string>, bool}>|null $instance
	 */
	private function classifyPath(
		FormShape $shape,
		array $segments,
		Expr $node,
		string $displayName,
		Scope $scope,
		?array $instance = null
	): FormReadVerdict
	{
		$walk = ShapePath::walk($shape, $segments);

		$hop = $walk->getReplicatorHop();
		if ($hop !== null) {
			return $this->classifyReplicatorPath($hop[0]->getOwn(), $hop[1], $node, $displayName, $scope);
		}

		if ($walk->getOutcome() === ComponentPathWalk::OUTCOME_INVALID_NAME) {
			return FormReadVerdict::certain(
				RuleErrorBuilder::message(
					"Form component path '" . $displayName . "' has an invalid segment '" . $walk->getSegment() . "'.",
				)
					->identifier('orisai.nette.component.shapeInvalidComponentName')
					->tip('A component name must be a non-empty alphanumeric string.')
					->line($node->getStartLine())
					->build(),
			);
		}

		if (
			$walk->isLeaf()
			|| $walk->getOutcome() === ComponentPathWalk::OUTCOME_MISSING
		) {
			return $this->classifyLeaf(
				$walk->getShape(),
				$walk->getSegment(),
				$node,
				false,
				$displayName,
				$scope,
				$walk->isLeaf() ? $instance : null,
			);
		}

		return FormReadVerdict::none();
	}

	/**
	 * A path that has reached a replicator - either directly (the accessed expression's own type IS
	 * a FormReplicatorType) or through a '-'-joined segment (classifyPath() above). A FIRST segment
	 * that is decimal or that the own children lack is a ROW the replicator's createComponent()
	 * creates on the read (owner's ruling 2026-11-27) - never missing, and not judged below it.
	 * A name of an own child (e.g. `$rep->addSubmit('addNode', …)`) is classified against the own
	 * shape like any other path.
	 *
	 * @param non-empty-list<string> $segments
	 */
	private function classifyReplicatorPath(
		FormShape $ownShape,
		array $segments,
		Expr $node,
		string $displayName,
		Scope $scope
	): FormReadVerdict
	{
		if (ShapePath::isRowSegment($ownShape, $segments[0])) {
			return FormReadVerdict::none();
		}

		return $this->classifyPath($ownShape, $segments, $node, $displayName, $scope);
	}

	// The form instances a read may be on, where the analysis knows them: the path of literal names the class reads it
	// at from `$this`, or the forms the createComponent<Name>() factories of the class append a handler to, or the
	// components the forms a helper is handed are held at (the handler's tier), read on the first parameter unwritten
	// before the read; each the class, the path and the classes of the form.

	/**
	 * @return non-empty-list<array{string, string, non-empty-list<string>, bool}>|null
	 */
	private function instances(Expr $receiver, Expr $read, Type $base, Scope $scope): ?array
	{
		$classes = $base->getObjectClassNames();
		if (!$scope->isInClass() || $scope->getClassReflection()->isAnonymous() || $classes === []) {
			return null;
		}

		$owner = $scope->getClassReflection()->getName();
		$path = ChildRead::pathFromThis($receiver, $scope);
		if ($path !== null) {
			return $path === '' ? null : [$this->instance($owner, $path, $classes, $scope)];
		}

		$function = $scope->getFunction();
		if (
			!$receiver instanceof Variable
			|| !is_string($receiver->name)
			|| $function === null
			|| $scope->isInAnonymousFunction()
			|| !$function instanceof MethodReflection
			|| ($function->getVariants()[0]->getParameters()[0] ?? null) === null
			|| $function->getVariants()[0]->getParameters()[0]->getName() !== $receiver->name
			|| ValuesOrigin::lastAssignBefore($this->model, $receiver, $read, $scope) !== null
		) {
			return null;
		}

		$factories = $this->shapes->handlerFactories($owner, $function->getName())
			?? $this->shapes->handlerParam($owner, $function->getName(), 0)->getHandedPaths();
		if ($factories === []) {
			return null;
		}

		$instances = [];
		foreach ($factories as $factory) {
			$instances[] = $this->instance($owner, $factory, $classes, $scope);
		}

		return $instances;
	}

	// The classes of the object the tree holds at the path where the trace created it, so that they are exact, else
	// those the read's type names.

	/**
	 * @param non-empty-list<string> $classes
	 * @return array{string, string, non-empty-list<string>, bool}
	 */
	private function instance(string $owner, string $path, array $classes, Scope $scope): array
	{
		$created = $this->existence->createdClasses($owner, $path, $scope);

		return [$owner, $path, $created ?? $classes, $created !== null];
	}

	// A shape open only because code outside the method building it mutates the form in a way the shape's fold cannot
	// read, or holding names only such code adds: the adds of first-party code to the instance decide, at the end of the
	// run. A closed shape keeps its answer.
	private static function openOnlyOutside(FormShape $shape): bool
	{
		$reasons = array_merge($shape->getUnknown()->getReasons(), $shape->getUnknown()->getNameReasons());
		foreach ($reasons as $reason) {
			if ($reason !== UnknownReason::EXTERNAL_MUTATION_UNMODELLED) {
				return false;
			}
		}

		return $reasons !== [] || $shape->getOutsideNames() !== [];
	}

	private function guarded(Expr $receiver, Expr $nameExpr, Expr $read, Scope $scope): bool
	{
		if (ExistenceGuard::guarded($receiver, $nameExpr, $scope)) {
			return true;
		}

		if (!$receiver instanceof Variable || !self::isPhpFile($scope)) {
			return false;
		}

		$aliased = ReadPoint::aliasOf($this->model->fileStatements($scope), $read, $receiver);

		return $aliased !== null && ExistenceGuard::guarded($aliased, $nameExpr, $scope);
	}

	// A name the form holds on some paths only is there where a statement that certainly ran before the read added it.
	private function addedBefore(Expr $read, string $name, string $displayName, Scope $scope): bool
	{
		return $displayName === $name
			&& ($read instanceof ArrayDimFetch || $read instanceof MethodCall)
			&& self::isPhpFile($scope)
			&& ReadPoint::addedBefore(
				$this->model->fileStatements($scope),
				$read,
				$read->var,
				$name,
				fn (VariableEffects $body, ?ClassLike $class, ?string $context): bool => $this->scoped->complete(
					$scope->getFile(),
					$body,
					$class,
					$context,
				),
				ReadPoint::finality($this->finality, $scope),
				$scope->isInTrait() && $scope->isInClass() ? $scope->getClassReflection()->getName() : null,
			);
	}

	private static function isPhpFile(Scope $scope): bool
	{
		return substr($scope->getFile(), -4) === '.php';
	}

	private function reasons(FormShape $shape): string
	{
		return implode(',', array_values(array_unique(array_merge(
			$shape->getUnknown()->getReasons(),
			$shape->getUnknown()->getNameReasons(),
		))));
	}

	private static function presence(FormShape $shape, string $name): ?string
	{
		if (isset($shape->getSlots()[$name])) {
			return $shape->getSlots()[$name]->getPresence();
		}

		if (isset($shape->getContainers()[$name])) {
			return $shape->getContainerPresence()[$name] ?? Certainty::HAPPENS;
		}

		if (isset($shape->getReplicators()[$name])) {
			return $shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS;
		}

		return isset($shape->getComponentTypes()[$name]) ? $shape->componentTypePresence($name) : null;
	}

}
