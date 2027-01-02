<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Shape\PassedReads;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\ValuesOrigin;
use OriPhpstan\Nette\Forms\Rule\Effects\ScopedBodies;
use OriPhpstan\Nette\Forms\Shape\ComponentPathWalk;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shape\VariantTip;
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
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_string;
use function substr;

/**
 * The one decision on a read of a form child by name, asked by FormShapeUnknownAccessRule for its findings and by
 * FormAccessExpressionTypeResolver for the read's type.
 */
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

	private ?OverriddenReads $overridden;

	private ?ReadConditions $conditions;

	public function __construct(
		ContainerModel $model,
		ReflectionProvider $reflectionProvider,
		ChildExistence $existence,
		FormShapes $shapes,
		ScopedBodies $scoped,
		?Finality $finality = null,
		?OverriddenReads $overridden = null,
		?ReadConditions $conditions = null
	)
	{
		$this->conditions = $conditions;
		$this->overridden = $overridden;
		$this->finality = $finality;
		$this->scoped = $scoped;
		$this->model = $model;
		$this->reflectionProvider = $reflectionProvider;
		$this->existence = $existence;
		$this->shapes = $shapes;
		$this->hop = new ExistenceCheckHop($reflectionProvider, $overridden);
		$this->container = new ObjectType(NetteContainer::class);
	}

	/**
	 * Whether the hop of an existence check is one FormExistenceCheckConstantRule reports as never held.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	public function judgeCheckedHop(ArrayDimFetch $node, Scope $scope): bool
	{
		return $this->hop->neverHeld($node, $scope);
	}

	public function judge(Expr $node, Scope $scope): FormReadVerdict
	{
		return $this->unlessOverridden($this->judgeAsHeld($node, $scope), $node, $scope);
	}

	/**
	 * The verdict, or that the read is not checked where an override of offsetGet() may give a child the form lacks, and
	 * that the child may exist where only a subclass has the override.
	 */
	private function unlessOverridden(FormReadVerdict $verdict, Expr $node, Scope $scope): FormReadVerdict
	{
		$read = $verdict->isOfExistence() ? ChildRead::of($node) : null;
		if ($this->overridden === null || $read === null) {
			return $verdict;
		}

		$name = ComponentPath::offsetNames($scope->getType($read[1]))[0];
		$override = $this->overridden->of($node, $scope);
		if ($override !== null) {
			return $verdict->readThrough(
				$override,
				$name,
				implode('|', $scope->getType($read[0])->getObjectClassNames()),
			);
		}

		$reason = $verdict->isPossiblyMissing() ? null : $this->overridden->subclassReasonOf($node, $scope);
		if ($reason === null) {
			return $verdict;
		}

		return $verdict->getPending() === null && ExistenceGuard::handled(
			$node,
			$scope,
			$this->reflectionProvider,
			$this->overridden,
		)
			? FormReadVerdict::none()
			: $verdict->openedBy($reason, $name, $node->getStartLine());
	}

	private function judgeAsHeld(Expr $node, Scope $scope): FormReadVerdict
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

		return FormReadVerdict::none(); // @codeCoverageIgnore its callers hand property fetches, offsets and method calls only
	}

	/**
	 * `getComponent($name, false)` of a name the throwing read of which is certainly missing: it returns null.
	 */
	public function judgeLookup(MethodCall $node, Scope $scope): FormReadVerdict
	{
		return $node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true
			? FormReadVerdict::none()
			: $this->unlessOverridden($this->processMethodCall($node, $scope, true), $node, $scope);
	}

	/**
	 * getComponent($name) and offsetGet($name), the throwing access equivalent to `$form[$name]`; the no-throw
	 * `getComponent($name, false)` is left alone, like isset($form[$name]).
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
			return FormReadVerdict::none(); // @codeCoverageIgnore judgeLookup() is asked for getComponent() only
		}

		$base = $scope->getType($node->var);

		$strings = ComponentPath::argumentNames($node, $scope);
		if (
			count($strings) !== 1
			|| !$this->mayHoldNamedChildren($base)
			|| ($base instanceof UnionType && $base->hasOffsetValueType(new ConstantStringType($strings[0]))->yes())
			|| (!$lookup && $this->guarded($node->var, $args[0]->value, $node, $scope))
		) {
			return FormReadVerdict::none();
		}

		if ($base instanceof FormReplicatorType) {
			$name = $strings[0];

			return $this->classifyReplicatorPath(
				new ReplicatorShape($base->getRowType()->getFormShape(), $base->getOwnFormShape()),
				$base->getClassName(),
				ComponentPath::split($name),
				$node,
				$name,
				$scope,
			);
		}

		$shape = $this->componentShape($node->var, $node, $base, $scope);

		return $shape === null ? FormReadVerdict::none() : $this->classify(
			$shape,
			$strings[0],
			$node,
			false,
			$scope,
			null,
			$this->instances($node->var, $node, $base, $scope),
		);
	}

	/**
	 * Whether the call is one judge() and judgeLookup() decide: any other call is no read of a child.
	 */
	public static function readsChildByName(MethodCall $node): bool
	{
		return $node->name instanceof Identifier
			&& !$node->isPartialFunctionApplication()
			&& in_array($node->name->toString(), ['getComponent', 'offsetGet'], true);
	}

	/**
	 * Whether a read is judged on the receiver: a replicator or one resolvedShape() can give a shape.
	 */
	private function mayHoldNamedChildren(Type $base): bool
	{
		return $base instanceof FormReplicatorType
			|| $base instanceof FormShapeType
			|| $this->container->isSuperTypeOf($base)->yes();
	}

	/**
	 * The shape of a form or container read by name: its carrier, or the shape the analysis resolves for a receiver
	 * typed by its class alone (an event handler's parameter, a component read in another method).
	 */
	private function componentShape(Expr $receiver, Expr $read, Type $base, Scope $scope): ?FormShape
	{
		$shape = $this->resolvedShape($receiver, $read, $base, $scope);

		return $shape !== null
			&& $this->capturedByClosure($receiver, $read, $scope)
			&& !($receiver instanceof Variable
				&& FormShapeType::joinedShape($base) !== null
				&& $this->model->isReadInPlace($receiver, $scope))
			? $shape->withUnknownReason(UnknownReason::DEFERRED_READ)
			: $shape;
	}

	private function resolvedShape(Expr $receiver, Expr $read, Type $base, Scope $scope): ?FormShape
	{
		$carried = FormShapeType::joinedShape($base);
		if ($carried !== null) {
			return $carried;
		}

		if (!$this->container->isSuperTypeOf($base)->yes()) {
			return null; // @codeCoverageIgnore its callers judge a shape, a replicator or a container only
		}

		$shape = $this->model->resolveFormShapeFromExpression($receiver, $scope);
		if ($shape !== null || !$receiver instanceof Variable || !is_string($receiver->name)) {
			return $shape;
		}

		$assign = ValuesOrigin::assignAt($this->model, $receiver, $read, $scope);

		return $assign !== null
			&& ValuesOrigin::variablesKeptBetween($this->model, $assign->expr, $assign, $read, $scope)
			? $this->model->resolveFormShapeFromExpression($assign->expr, $scope)
			: null;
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
		// A write (`$form['x'] = $control`, `unset($form['x'])`) reads nothing; isset() of the same access around it, or before
		// it with an early return, proved it there, also of the read a variable is an alias of.
		if (
			$node->dim === null
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
		) {
			return FormReadVerdict::none();
		}

		$base = $scope->getType($node->var);

		$strings = ComponentPath::offsetNames($scope->getType($node->dim));
		if (
			count($strings) !== 1
			|| (!$base instanceof FormValuesObjectShapeType && !$this->mayHoldNamedChildren($base))
			|| ($base instanceof UnionType && $base->hasOffsetValueType(new ConstantStringType($strings[0]))->yes())
			|| $this->guarded($node->var, $node->dim, $node, $scope)
		) {
			return FormReadVerdict::none();
		}

		$name = $strings[0];

		if ($base instanceof FormReplicatorType) {
			return $this->classifyReplicatorPath(
				new ReplicatorShape($base->getRowType()->getFormShape(), $base->getOwnFormShape()),
				$base->getClassName(),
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
	 * The component-side entry point: splits the name on the separator for the shared ShapePath walk, as getComponent()
	 * descends a joined name; the values side never splits.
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
		$caught = !$isValues && ExistenceGuard::handled($node, $scope, $this->reflectionProvider, $this->overridden);
		if (!$isValues && $instance !== null && $shape->isOutside($name)) {
			return FormReadVerdict::pending($instance, $name, $caught, Certainty::MAYBE);
		}

		if (
			!$isValues
			&& ShapePath::heldPresence($shape, $name) === Certainty::MAYBE
			&& !$this->addedBefore($node, $name, $displayName, $scope)
		) {
			return $this->heldOnSomePaths($displayName, $node, $scope, $shape, $name);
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

		// A control contributing no value (a submit or image button, a custom add* returning one) still exists: the shape
		// records it in componentTypes, never in slots.
		if (isset($shape->getComponentTypes()[$name])) {
			return FormReadVerdict::none();
		}

		// An open shape may hold the name, so an explicit read of it is possibly missing; an add that certainly ran before the
		// read in its own code proves the name whatever the shape held before.
		if (!$this->isAbsentInPlace($shape, $node, $scope) && $this->addedBefore($node, $name, $displayName, $scope)) {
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

		if ($this->mayBeAddedByTemplate($name, $scope)) {
			return $caught ? FormReadVerdict::none() : FormReadVerdict::possible(
				RuleErrorBuilder::message("Form component '" . $displayName . "' may not exist.")
					->identifier('orisai.nette.component.possiblyNoSuchComponent')
					->tip(
						'The template adds it, or a component under a name the analysis does not know, but not on every path'
						. ' to the read. Check it with isset() or getComponent($name, false) first.',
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
	 * Whether a form lacking the name lacks it at each run of the closure reading it: a removal between the creation of
	 * the closure and its run is in the shape, not in the statements before the read.
	 */
	private function isAbsentInPlace(FormShape $shape, Expr $node, Scope $scope): bool
	{
		$receiver = $node instanceof ArrayDimFetch || $node instanceof MethodCall ? $node->var : null;

		return $receiver instanceof Variable
			&& !$shape->getUnknown()->hasUnknown()
			&& !$shape->getUnknown()->hasNameUnknown()
			&& $this->model->isReadInPlace($receiver, $scope);
	}

	/**
	 * Maps the shared ShapePath walk onto the absence question: a missing intermediate segment is classified as a missing
	 * leaf, an invalid name is reported whatever the shape holds, a segment not proven a container degrades.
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
			$onEveryPath = ShapePath::walk($shape, $segments, true)->getReplicatorHop() !== null;

			return $this->classifyReplicatorPath(
				$hop[0],
				$onEveryPath ? $walk->getShape()->getComponentTypes()[$walk->getSegment()] ?? '' : null,
				$hop[1],
				$node,
				$displayName,
				$scope,
			);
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
			$verdict = $this->classifyLeaf(
				$walk->getShape(),
				$walk->getSegment(),
				$node,
				false,
				$displayName,
				$scope,
				$walk->isLeaf() ? $instance : null,
			);

			$missing = $verdict->isNone()
				? $this->throughPossiblyMissing($shape, $segments, $node, $displayName, $scope)
				: null;

			return $missing === null
				? $verdict
				: $this->heldOnSomePaths($displayName, $node, $scope, ...$missing);
		}

		return FormReadVerdict::none();
	}

	/**
	 * The first container a joined name leads through that the form holds on some paths only and no check proves.
	 *
	 * @param non-empty-list<string> $segments
	 * @return array{FormShape, string}|null the shape holding it and its name
	 */
	private function throughPossiblyMissing(
		FormShape $shape,
		array $segments,
		Expr $node,
		string $displayName,
		Scope $scope
	): ?array
	{
		if (!$node instanceof ArrayDimFetch && !$node instanceof MethodCall) {
			return null; // @codeCoverageIgnore a joined name is read by an offset or a call
		}

		$current = $shape;
		$path = [];
		foreach (array_slice($segments, 0, -1) as $segment) {
			$path[] = $segment;
			if (
				ShapePath::heldPresence($current, $segment) === Certainty::MAYBE
				&& implode('-', $segments) === $displayName
				&& !$this->provenAt($node->var, $path, ChildRead::isByOffset($node), $scope)
				&& !$this->addedBefore($node, $displayName, $displayName, $scope)
			) {
				return [$current, $segment];
			}

			$current = $current->getContainers()[$segment] ?? null;
			if ($current === null) {
				return null;
			}
		}

		return null;
	}

	/**
	 * Whether the scope proves the component at the path, by whichever split of it into names.
	 *
	 * @param non-empty-list<string> $path
	 */
	private function provenAt(Expr $receiver, array $path, bool $byOffset, Scope $scope): bool
	{
		for ($length = count($path); $length > 0; $length--) {
			$name = new String_(implode('-', array_slice($path, 0, $length)));
			$rest = array_slice($path, $length);
			if (
				$rest === []
					? ExistenceGuard::guarded($receiver, $name, $scope)
						|| PassedReads::isPassed($receiver, $name, $byOffset, $scope, $this->overridden)
					: $this->provenAt(new ArrayDimFetch($receiver, $name), $rest, false, $scope)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return string|null the name the container of the read child is read by, null where the code reads it from a variable
	 */
	private static function containerRead(Expr $node, string $displayName, Scope $scope): ?string
	{
		$path = ComponentPath::split($displayName);
		if (count($path) > 1) {
			return $path[count($path) - 2];
		}

		$container = $node instanceof ArrayDimFetch || $node instanceof MethodCall ? $node->var : null;
		$name = $container instanceof ArrayDimFetch
			? $container->dim
			: ($container instanceof MethodCall && !$container->isPartialFunctionApplication()
				? $container->getArgs()[0]->value ?? null : null);
		$names = $name === null ? [] : ComponentPath::offsetNames($scope->getType($name));
		$read = count($names) === 1 ? ComponentPath::split($names[0]) : [];

		return $read === [] ? null : $read[count($read) - 1];
	}

	/**
	 * @param FormShape $shape the form or container holding the child on some paths only
	 */
	private function heldOnSomePaths(
		string $displayName,
		Expr $node,
		Scope $scope,
		FormShape $shape,
		string $name
	): FormReadVerdict
	{
		if (ExistenceGuard::handled($node, $scope, $this->reflectionProvider, $this->overridden)) {
			return FormReadVerdict::none();
		}

		$origin = $shape->getOrigin();
		$class = $shape->getClassName();
		$variants = $class !== null
			&& $this->reflectionProvider->hasClass($class)
			&& !$this->reflectionProvider->getClass($class)->is(Form::class)
				? VariantTip::of($origin, self::containerRead($node, $displayName, $scope), $name)
				: null;
		$lookAlike = $this->conditions === null
			? null
			: $this->conditions->lookAlike($node, $scope, $origin, $name);

		return FormReadVerdict::possible(
			RuleErrorBuilder::message("Form component '" . $displayName . "' may not exist.")
				->identifier('orisai.nette.component.possiblyNoSuchComponent')
				->tip(
					'The form holds it on some paths only.'
					. ($variants === null ? '' : ' ' . $variants)
					. ' ' . ($lookAlike ?? 'Check it with isset() or getComponent($name, false) first.'),
				)
				->line($node->getStartLine())
				->build(),
		);
	}

	/**
	 * A path that reached a replicator, directly or through a joined segment: a first segment that is decimal or no own
	 * child is a row, which the read creates or which may be missing; an own child's is classified as any path.
	 *
	 * @param string|null $class the replicator's class, empty where it is unknown, null where the form may lack the replicator
	 * @param non-empty-list<string> $segments
	 */
	private function classifyReplicatorPath(
		ReplicatorShape $replicator,
		?string $class,
		array $segments,
		Expr $node,
		string $displayName,
		Scope $scope
	): FormReadVerdict
	{
		$own = $replicator->getOwn();
		if (!ShapePath::isRowSegment($own, $segments[0])) {
			return $this->classifyPath($own, $segments, $node, $displayName, $scope);
		}

		if ($class !== null && $this->createsRows($class, $scope)) {
			$below = array_slice($segments, 1);

			return $below === [] || !ShapePath::isCertainRowSegment($own, $segments[0])
				? FormReadVerdict::none()
				: $this->classifyPath($replicator->getInner(), $below, $node, $displayName, $scope);
		}

		return $this->addedBefore($node, $segments[0], $displayName, $scope)
			|| ExistenceGuard::handled($node, $scope, $this->reflectionProvider, $this->overridden)
			? FormReadVerdict::none()
			: FormReadVerdict::possible(
				RuleErrorBuilder::message("Form component '" . $displayName . "' may not exist.")
					->identifier('orisai.nette.component.possiblyNoSuchComponent')
					->tip(
						$class === null
							? 'The form holds the replicator on some paths only. Check it with isset() or'
								. ' getComponent($name, false) first.'
							: 'The replicator holds the rows added to it, and a read creates none. Iterate the rows, or check it'
								. ' with isset() or getComponent($name, false) first.',
					)
					->line($node->getStartLine())
					->build(),
			);
	}

	/**
	 * Whether reading a row the replicator lacks creates it: its class overrides createComponent().
	 */
	private function createsRows(string $class, Scope $scope): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false; // @codeCoverageIgnore a shape names a replicator class PHPStan knows
		}

		$replicator = $this->reflectionProvider->getClass($class);
		$tracked = $replicator->isAnonymous() ? $replicator->getParentClass() : $replicator;
		if ($tracked !== null && $scope instanceof DependencyTracker) {
			$scope->trackClassDependency($tracked->getName());
		}

		return ContainerLazyRead::isCreationOverridden($replicator->getNativeReflection());
	}

	/**
	 * The form instances a read may be on: by the path of literal names the class reads it at from `$this`, the forms the
	 * class's createComponent<Name>() factories append a handler to, or the components the forms a helper is handed are at.
	 *
	 * @return non-empty-list<array{string, string, non-empty-list<string>, bool}>|null each the class, the path and the classes of the form; null where the analysis does not know them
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
			|| !ValuesOrigin::parameterAt($this->model, $receiver, $read, $scope)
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

	/**
	 * The classes of the object the tree holds at the path where the trace created it, so that they are exact, else those
	 * the read's type names.
	 *
	 * @param non-empty-list<string> $classes
	 * @return array{string, string, non-empty-list<string>, bool}
	 */
	private function instance(string $owner, string $path, array $classes, Scope $scope): array
	{
		$created = $this->existence->createdClasses($owner, $path, $scope);

		return [$owner, $path, $created ?? $classes, $created !== null];
	}

	/**
	 * Whether the shape is open only because code outside the building method mutates the form unreadably, or holds names
	 * only such code adds, so that the adds of first-party code to the instance decide at the end of the run.
	 */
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

	/**
	 * Whether a statement that certainly ran before the read added the name the form holds on some paths only.
	 */
	private function addedBefore(Expr $read, string $name, string $displayName, Scope $scope): bool
	{
		return $displayName === $name
			&& ($read instanceof ArrayDimFetch || $read instanceof MethodCall)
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

	private function mayBeAddedByTemplate(string $name, Scope $scope): bool
	{
		return !self::isPhpFile($scope) && TemplateAdds::mayName(
			$this->model->fileStatements($scope),
			$name,
			fn (Expr $receiver): bool => !$this->container->isSuperTypeOf($scope->getType($receiver))->no(),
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

}
