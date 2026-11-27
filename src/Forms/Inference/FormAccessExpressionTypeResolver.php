<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Form as NetteForm;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Analyzer\AnalyzerStackFactory;
use OriPhpstan\Nette\Forms\Analyzer\FormShapeAnalyzer;
use OriPhpstan\Nette\Forms\Analyzer\MappedTypeDetector;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use OriPhpstan\Nette\Forms\Support\MappedTypeDefault;
use OriPhpstan\Nette\Forms\Type\FormControlType;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function assert;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function spl_object_id;
use function strtolower;

final class FormAccessExpressionTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private Parser $parser;

	private EnclosingFunctionLikeLocator $locator;

	private FormShapeAnalyzer $analyzer;

	private FormFileIndex $index;

	/** @var array<string, true> */
	private array $resolving = [];

	private ?ClassMethod $assignmentsOf = null;

	/** @var array<string, int> */
	private array $assignments = [];

	private SubmitterContext $submitters;

	private ShapeSelection $selection;

	/**
	 * @param list<string> $analysedPaths
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		Parser $parser,
		Parser $richParser,
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		ContainerModel $model,
		ShapeSelection $selection,
		array $analysedPaths = []
	)
	{
		$this->selection = $selection;
		$this->submitters = new SubmitterContext($model);
		// PHPStan builds type extensions with the container, before the reflection provider knows the
		// analysed paths (and in the stub validator's container too), so validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->locator = new EnclosingFunctionLikeLocator();
		$this->analyzer = AnalyzerStackFactory::build($catalogReader, $cache, $richParser, $analysedPaths);
		$this->index = new FormFileIndex($parser, $this->locator, new IntraProceduralFormGate());
	}

	/**
	 * Inside an onSuccess callback the form is valid, so getValues() projects the
	 * post-validation (filled) shape — required fields are non-null/non-empty.
	 */
	private function isValidatedContext(Expr $expr, Scope $scope): bool
	{
		return EventContextLocator::enclosingEventName(
			$this->parser->parseFile($scope->getFile()),
			$expr,
		) === 'onSuccess';
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'values'
		) {
			return $this->valuesPropertyType($expr, $scope);
		}

		// Own-file gates only, ahead of the frame every other expression of the project would open.
		if (!$this->index->hasAnyTrackedForm($scope->getFile())) {
			return null;
		}

		return $this->cache->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		if (!$this->index->hasAnyTrackedForm($scope->getFile())) {
			return null;
		}

		$this->guard->validate();

		if ($expr instanceof MethodCall) {
			return $this->methodCallType($expr, $scope);
		}

		if ($expr instanceof ArrayDimFetch) {
			return $this->offsetType($expr, $scope);
		}

		return $expr instanceof Variable ? $this->variableType($expr, $scope) : null;
	}

	private function variableType(Variable $expr, Scope $scope): ?Type
	{
		if (!is_string($expr->name)) {
			return null;
		}

		// phpstan-nette compatibility — load-bearing, do not change to a DynamicMethodReturnTypeExtension:
		// PHPStan 2.1.x UNIONS the non-null results of ALL matching DynamicMethodReturnTypeExtensions, and
		// phpstan-nette's FormContainerValuesDynamicReturnTypeExtension ALWAYS returns non-null
		// (ObjectType 'Nette\Utils\ArrayHash') for getValues(). A method-return extension here would yield a
		// polluted `FormShape|ArrayHash` union. ExpressionTypeResolverExtension runs first and short-circuits
		// on the first non-null, so returning a carrier here cleanly OVERRIDES phpstan-nette while returning
		// null cleanly DEFERS to it (interprocedural / non-analysable forms stay exactly as before).
		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$fn = $this->index->enclosingFunctionLike($scope->getFile(), $expr);
			$tracked = $fn === null ? null : $this->index->trackedVariable($scope->getFile(), $fn, $expr->name);
			if ($fn === null || $tracked === null) {
				return $fn instanceof ClassMethod ? $this->tracedOnly($expr, $fn, $scope) : null;
			}

			$shape = $this->index->formShape(
				$scope->getFile(),
				$fn,
				$tracked,
				fn (): FormShape => $this->analyzer->analyzeFormValue(
					$expr,
					$fn,
					$this->locator->taggedRecords($fn, $scope),
					$scope,
				),
			);

			$method = ($fn instanceof ClassMethod && $fn->name->toLowerString() === strtolower(
				(string) $scope->getFunctionName(),
			)) || (($fn instanceof Closure || $fn instanceof ArrowFunction) && !self::declares($fn, $expr->name))
				? self::localOf($expr, $scope)
				: null;
			if ($method !== null) {
				$shape = $this->selection->local(
					$method[0],
					$method[1],
					$expr->name,
					$expr->getStartFilePos(),
					$shape,
				) ?? $shape;
			}

			// A shape that names no class has nothing to wrap: FormShapeType IS an ObjectType, and an
			// ObjectType over a placeholder class name is a class core reports class.notFound against
			// on every later member access, not a degrade. Returning null is the degrade this method
			// already documents above - the variable keeps whatever its own declared type says and
			// phpstan-nette answers for it, exactly as for an interprocedural or non-analysable form.
			// The `\mixed` spelling is checked through the shared predicate rather than against null
			// alone, because analyzeFormValue() writes that class deliberately for an entry it could
			// not type, and this carrier is the one place it could have escaped as a type.
			$className = $shape->getClassName();

			return ReturnShapeSupport::isClassNameUnresolved($className)
				? null
				: new FormShapeType($className, $shape);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	// A local of the method the old engine's in-file walk does not track, assigned once (a form a call returns, one the
	// trace alone knows holds a form): the trace's form at the read, where the body created it and no container holds
	// it. A local assigned twice is left to neither engine: a read of a name added to the form the local held before
	// is no certain finding by FormReadNarrowingTest's guard (TracedLocalFormPositions TP-05).
	private function tracedOnly(Variable $expr, ClassMethod $fn, Scope $scope): ?Type
	{
		$method = $scope->isInAnonymousFunction() ? null : self::localOf($expr, $scope);
		if (
			$method === null
			|| !(new ObjectType(NetteForm::class))->isSuperTypeOf($scope->getType($expr))->yes()
			|| ($this->assignments($fn)[$expr->name] ?? 0) !== 1
		) {
			return null;
		}

		$shape = $this->selection->tracedLocal($method[0], $method[1], (string) $expr->name, $expr->getStartFilePos());
		$className = $shape === null ? null : $shape->getClassName();

		return $shape === null || ReturnShapeSupport::isClassNameUnresolved($className)
			? null
			: new FormShapeType($className, $shape);
	}

	/**
	 * @return array<string, int>
	 */
	private function assignments(ClassMethod $method): array
	{
		if ($this->assignmentsOf === $method) {
			return $this->assignments;
		}

		$counts = [];
		foreach ((new NodeFinder())->find(
			$method->stmts ?? [],
			static fn (Node $node): bool => ($node instanceof Assign || $node instanceof AssignRef)
				&& $node->var instanceof Variable
				&& is_string($node->var->name),
		) as $assign) {
			assert(($assign instanceof Assign || $assign instanceof AssignRef) && $assign->var instanceof Variable);
			$name = (string) $assign->var->name;
			$counts[$name] = ($counts[$name] ?? 0) + 1;
		}

		$this->assignmentsOf = $method;

		return $this->assignments = $counts;
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private static function declares($closure, string $name): bool
	{
		foreach ($closure->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				return true;
			}
		}

		return false;
	}

	// The class and method whose body creates the local: no `$this`, no parameter, which holds what a caller hands it,
	// which a trace of the method alone does not know.

	/**
	 * @return array{string, string}|null
	 */
	private static function localOf(Variable $expr, Scope $scope): ?array
	{
		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if (
			!is_string($expr->name)
			|| $expr->name === 'this'
			|| $class === null
			|| $class->isAnonymous()
			|| !$function instanceof MethodReflection
		) {
			return null;
		}

		foreach ($function->getVariants()[0]->getParameters() as $parameter) {
			if ($parameter->getName() === $expr->name) {
				return null;
			}
		}

		return [$class->getName(), $function->getName()];
	}

	// PHPStan 2.3 resolves a variable's carrier outside Scope::getType(), while the analyzer's own
	// getType() of that variable inside the resolution caches the uncarried type in the scope, so
	// a receiver read through the scope can miss the carrier.
	private function receiverType(Expr $var, Scope $scope): Type
	{
		return ($var instanceof Variable ? $this->variableType($var, $scope) : null) ?? $scope->getType($var);
	}

	private function offsetType(ArrayDimFetch $expr, Scope $scope): ?Type
	{
		if ($expr->dim === null) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$baseType = $this->receiverType($expr->var, $scope);
			if ($baseType instanceof FormReplicatorType) {
				// Delegates to the type's own getOffsetValueType(): an integer offset is the inner
				// row (identical to the old hard-coded reconstruction below), a constant string
				// matching a child added straight onto the replicator holder (e.g. an "addNode"
				// submit button) is THAT child's type, and anything else degrades to IComponent -
				// never hard-coding the row for every offset regardless of what it actually is.
				return $baseType->getOffsetValueType($scope->getType($expr->dim));
			}

			if (!$baseType instanceof FormShapeType) {
				return null;
			}

			$strings = $scope->getType($expr->dim)->getConstantStrings();
			if ($strings === []) {
				return null;
			}

			// Nette's Container::getComponent() splits a name on IComponent::NameSeparator and descends
			// recursively (vendor/nette/component-model/src/ComponentModel/Container.php:116), so
			// $form['filter']['rep-addNode'] is the SAME lookup as $form['filter']['rep']['addNode'] at
			// runtime. Both spellings go through the shared ShapePath walk here; a name with no
			// separator is a one-segment path, which the projector resolves with plain offset().
			if (count($strings) === 1) {
				$type = FormShapeProjector::offsetPath(
					$baseType->getFormShape(),
					ComponentPath::split($strings[0]->getValue()),
				);

				// A name an open shape does not know is any component, as Nette's offsetGet() declares it.
				$shape = $baseType->getFormShape();
				$name = $strings[0]->getValue();
				$known = isset($shape->getSlots()[$name])
					|| isset($shape->getContainers()[$name])
					|| isset($shape->getReplicators()[$name])
					|| isset($shape->getComponentTypes()[$name]);

				$open = $shape->getUnknown()->hasUnknown() || $shape->getUnknown()->hasNameUnknown();

				return $type instanceof MixedType && !$known && $open ? new ObjectType(IComponent::class) : $type;
			}

			$types = [];
			foreach ($strings as $string) {
				$type = FormShapeProjector::offsetPath(
					$baseType->getFormShape(),
					ComponentPath::split($string->getValue()),
				);
				if ($type === null || $type instanceof ErrorType || $type instanceof MixedType) {
					return null;
				}

				$types[] = $type;
			}

			return TypeCombinator::union(...$types);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	private function methodCallType(MethodCall $expr, Scope $scope): ?Type
	{
		if (!$expr->name instanceof Identifier || $expr->isPartialFunctionApplication()) {
			return null;
		}

		$method = $expr->name->toString();
		if ($method === 'getValue') {
			return $this->getValueType($expr, $scope);
		}

		if (in_array($method, ['getValues', 'getUntrustedValues', 'getUnsafeValues'], true)) {
			return $this->getValuesType($expr, $method, $scope);
		}

		return null;
	}

	private function getValueType(MethodCall $expr, Scope $scope): ?Type
	{
		if (count($expr->getArgs()) !== 0) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$receiver = $this->receiverType($expr->var, $scope);
			if (!$receiver instanceof FormControlType) {
				return null;
			}

			return $receiver->getFormGetValueType();
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	private function getValuesType(MethodCall $expr, string $method, Scope $scope): ?Type
	{
		$args = $expr->getArgs();
		if (count($args) > 1) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$hasArg = count($args) === 1 && !$scope->getType($args[0]->value)->isNull()->yes();
			$argType = $hasArg ? $scope->getType($args[0]->value) : null;

			$base = $this->receiverType($expr->var, $scope);
			if (!$base instanceof FormShapeType) {
				return null;
			}

			$filled = $base->isValidated() || $this->isValidatedContext($expr, $scope);
			$shape = $this->submitters->shapeAt($base->getFormShape(), $expr, $scope);

			if ($argType !== null) {
				if ($argType->isClassString()->yes()) {
					return $this->crateType($argType, $shape, $filled);
				}

				if ($argType->isTrue()->yes() || $this->isArrayLiteral($argType)) {
					return FormValuesProjector::projectArray($shape, $filled);
				}

				return null;
			}

			$receiver = $scope->getType($expr->var);
			if (
				$receiver->hasMethod($method)->yes()
				&& MappedTypeDefault::applies($receiver->getMethod($method, $scope), count($args) === 1)
			) {
				$mapped = $base->getFormShape()->getMappedType() ?? $this->mappedType($expr, $scope);
				if ($mapped !== null) {
					return new FormMappedValuesType($mapped, $base->getFormShape());
				}
			}

			return FormValuesProjector::projectObject($shape, ArrayHash::class, $filled);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	/**
	 * getValues($class) named a class, and which class decides whether the form's own values shape goes
	 * into it: a universal CRATE (ArrayHash, stdClass) is a bag Nette fills with the form's fields and
	 * carries no members of its own, so the projection is the only thing that can type a field read on
	 * it, while a mapped DTO declares its own properties and PHPStan types those natively.
	 * FormValuesProjector::isUniversalCrate() is the one place that line is drawn, asked here and by
	 * FormGetValuesDynamicReturnTypeExtension, which is the channel the same call takes when the
	 * receiver is not a tracked local.
	 *
	 * This used to hand back the bare class for BOTH, so `$form->getValues(stdClass::class)` resolved to
	 * `stdClass` with every field `mixed` inside the file that builds the form, while
	 * `$this['form']->getValues(stdClass::class)` in the same class kept `stdClass{name: string, …}`.
	 * The no-arg spelling never lost anything, which is why the gap survived: it is the crate ARGUMENT
	 * that was unreachable for the projection.
	 *
	 * A class-string the analysis cannot resolve to exactly one class name keeps the bare answer, which
	 * is the degrade this method already had - there is no shape to choose a crate for.
	 */
	private function crateType(Type $argType, FormShape $shape, bool $filled): Type
	{
		$object = $argType->getClassStringObjectType();
		$classNames = $object->getObjectClassNames();
		if (count($classNames) !== 1) {
			return $object;
		}

		$className = ltrim($classNames[0], '\\');

		return FormValuesProjector::isUniversalCrate($className)
			? FormValuesProjector::projectObject($shape, $className, $filled)
			: new FormMappedValuesType($className, $shape);
	}

	private function isArrayLiteral(Type $type): bool
	{
		$strings = $type->getConstantStrings();

		return count($strings) === 1 && $strings[0]->getValue() === 'array';
	}

	private function mappedType(MethodCall $expr, Scope $scope): ?string
	{
		if (!$expr->var instanceof Variable || !is_string($expr->var->name)) {
			return null;
		}

		$fn = $this->index->enclosingFunctionLike($scope->getFile(), $expr);
		if ($fn === null) {
			return null;
		}

		return MappedTypeDetector::detect($fn->getStmts() ?? [], $expr->var->name);
	}

	// SmartObject reads `$form->values` through getValues(), so the property is typed as that call wherever it is
	// answered: by the methodCallType() above for a tracked local, by FormGetValuesDynamicReturnTypeExtension otherwise.
	private function valuesPropertyType(PropertyFetch $expr, Scope $scope): ?Type
	{
		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf($scope->getType($expr->var))->yes()) {
				return null;
			}

			return $scope->getType(new MethodCall($expr->var, new Identifier('getValues'), [], $expr->getAttributes()));
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

}
