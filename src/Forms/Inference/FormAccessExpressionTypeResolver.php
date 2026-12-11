<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Rule\FormReadJudge;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Support\MappedTypeDefault;
use OriPhpstan\Nette\Forms\Type\FormControlType;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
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

	/** @var array<string, true> */
	private array $resolving = [];

	private SubmitterContext $submitters;

	private FormShapes $shapes;

	private ObjectType $container;

	private ObjectType $control;

	private ControlAnnotationValueTypeReader $catalog;

	private VisibleAdds $visible;

	private FormReadJudge $judge;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array<string, true>> */
	private array $receiverCalls = [];

	/** @var array<string, array<string, true>> */
	private array $storedValues = [];

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		Parser $parser,
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		ContainerModel $model,
		FormShapes $shapes,
		VisibleAdds $visible,
		FormReadJudge $judge,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->judge = $judge;
		$this->reflectionProvider = $reflectionProvider;
		$this->catalog = $catalogReader;
		$this->shapes = $shapes;
		$this->submitters = new SubmitterContext($model);
		// PHPStan builds type extensions with the container, before the reflection provider knows the
		// analysed paths (and in the stub validator's container too), so validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->container = new ObjectType(NetteContainer::class);
		$this->control = new ObjectType(BaseControl::class);
		$this->visible = $visible;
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

		$type = $this->answered($expr, $scope);

		return $type === null || !$this->isStored($expr, $scope) ? $type : FormShapeType::unpositioned($type);
	}

	// A form's shape is the form where the expression is read. A value written elsewhere - the value of an assignment, an
	// item of an array, what a closure returns or a generator yields - is kept by PHPStan as it was there, while the object
	// may change through another name before the copy is read: it carries the form's class alone.
	private function isStored(Expr $expr, Scope $scope): bool
	{
		$file = $scope->getFile();
		if (!isset($this->storedValues[$file])) {
			$stored = [];
			foreach ((new NodeFinder())->find(
				$this->parser->parseFile($file),
				static fn (Node $node): bool => $node instanceof Assign
					|| $node instanceof AssignRef
					|| $node instanceof ArrayItem
					|| $node instanceof Yield_
					|| $node instanceof ArrowFunction
					|| $node instanceof Closure,
			) as $node) {
				$values = [];
				if ($node instanceof Assign || $node instanceof AssignRef) {
					$values[] = $node->expr;
				} elseif ($node instanceof ArrayItem || $node instanceof Yield_) {
					$values[] = $node->value;
				} elseif ($node instanceof ArrowFunction) {
					$values[] = $node->expr;
				} else {
					assert($node instanceof Closure);
					foreach ((new NodeFinder())->find(
						$node->stmts,
						static fn (Node $inner): bool => $inner instanceof Return_,
					) as $return) {
						assert($return instanceof Return_);
						$values[] = $return->expr;
					}
				}

				foreach ($values as $value) {
					self::markStored($value, $stored);
				}
			}

			$this->storedValues[$file] = $stored;
		}

		return isset($this->storedValues[$file][$expr->getStartFilePos() . ':' . $expr->getEndFilePos()]);
	}

	/**
	 * @param array<string, true> $stored
	 */
	private static function markStored(?Expr $value, array &$stored): void
	{
		if ($value === null) {
			return;
		}

		$stored[$value->getStartFilePos() . ':' . $value->getEndFilePos()] = true;
		if ($value instanceof Ternary) {
			self::markStored($value->if ?? $value->cond, $stored);
			self::markStored($value->else, $stored);
		} elseif ($value instanceof Coalesce) {
			self::markStored($value->left, $stored);
			self::markStored($value->right, $stored);
		} elseif ($value instanceof Match_) {
			foreach ($value->arms as $arm) {
				self::markStored($arm->body, $stored);
			}
		} elseif ($value instanceof Assign || $value instanceof AssignRef) {
			self::markStored($value->expr, $stored);
		}
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function answered(Expr $expr, Scope $scope): ?Type
	{
		if ($expr instanceof Variable) {
			return $this->variableType($expr, $scope);
		}

		$judged = $expr instanceof ArrayDimFetch
			|| ($expr instanceof MethodCall && FormReadJudge::readsChildByName($expr));
		if ($judged && $this->certainlyMissing($expr, $scope)) {
			return new ErrorType();
		}

		if (
			$judged
			&& $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'getcomponent'
			&& count($expr->getArgs()) === 2
			&& $this->certainlyMissing($expr, $scope, true)
		) {
			return new NullType();
		}

		if ($expr instanceof ArrayDimFetch) {
			$type = $this->offsetType($expr, $scope);

			return $type !== null && FormShapeType::isPositionalIn($this->receiverType($expr->var, $scope))
				? FormShapeType::positioned($type)
				: $type;
		}

		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& in_array(
				$expr->name->toString(),
				['getValue', 'getValues', 'getUntrustedValues', 'getUnsafeValues'],
				true,
			)
		) {
			$key = 'narrowed|' . $scope->getFile() . '|' . spl_object_id($expr);
			if (isset($this->resolving[$key])) {
				return null;
			}

			$type = $this->cache->trackDependencies($scope, fn (): ?Type => $this->methodCallType($expr, $scope));

			return $type === null ? null : $this->narrowed($expr, $type, $scope, $key);
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'values'
		) {
			return $this->valuesPropertyType($expr, $scope);
		}

		return $expr instanceof CallLike ? $this->callResultType($expr, $scope) : null;
	}

	// A read FormShapeUnknownAccessRule reports as certainly missing at the read is PHPStan's error type, decided by the
	// rule's own judge, so PHPStan adds nothing on what follows the read; the same name read by `getComponent($name,
	// false)` is null, and a hop of an existence check FormExistenceCheckConstantRule reports as never held is an error
	// too. A read decided at the end of the run stays the
	// component model's type.

	/**
	 * @param ArrayDimFetch|MethodCall $expr
	 * @param Scope&DependencyTracker $scope
	 */
	private function certainlyMissing(Expr $expr, Scope $scope, bool $lookup = false): bool
	{
		$key = 'judged|' . ($lookup ? 'lookup|' : '') . $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$key])) {
			return false;
		}

		$this->resolving[$key] = true;
		try {
			return $this->cache->trackDependencies(
				$scope,
				fn (): bool => ($lookup && $expr instanceof MethodCall
					? $this->judge->judgeLookup($expr, $scope)
					: $this->judge->judge($expr, $scope))->isCertain()
					|| (!$lookup && $expr instanceof ArrayDimFetch && $this->judge->judgeCheckedHop($expr, $scope)),
			);
		} finally {
			unset($this->resolving[$key]);
		}
	}

	// PHPStan asks the extension before the type a condition specified for the expression, so a read under
	// `if ($form['x']->getValue())` keeps that narrowing only through the intersection.
	private function narrowed(Expr $expr, Type $type, Scope $scope, string $key): Type
	{
		if (!$scope->hasExpressionType($expr)->yes()) {
			return $type;
		}

		$this->resolving[$key] = true;
		try {
			$narrowed = TypeCombinator::intersect($type, $scope->getType($expr));
		} finally {
			unset($this->resolving[$key]);
		}

		return $narrowed instanceof NeverType ? $type : $narrowed;
	}

	// A local the trace holds a form in at the read: one the body created and no container holds (a form read through a
	// local alias of a component is the component's), on every path reaching the read. Only a local PHPStan already
	// knows holds a forms container is asked, so a body holding none is never traced; the trace answers each body once
	// and keeps the answer in the shape store. A rebound local holds the object the last assignment reaching the read
	// gave it, which never got the names added to the one it held before (TracedLocalFormPositions TP-05).

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function variableType(Variable $expr, Scope $scope): ?Type
	{
		$name = $expr->name;
		if (!is_string($name) || $name === 'this' || $scope->hasVariableType($name)->no()) {
			return null;
		}

		return $this->heldType($expr, $scope->getVariableType($name), $scope, fn (): ?LocalAnswer => $this->tracedLocal(
			$expr,
			$name,
			$scope,
		));
	}

	// The object a call gives where the body reads it (`$this->create()['x']`), as the body's trace holds the call's
	// result: a call whose body the trace does not follow gives nothing of the trace. A read by name is the component
	// tree's.

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function callResultType(CallLike $expr, Scope $scope): ?Type
	{
		if (
			$expr->isFirstClassCallable()
			|| (($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
				&& (!$expr->name instanceof Identifier
					|| in_array($expr->name->toLowerString(), ['getcomponent', 'offsetget'], true)))
			|| ($expr instanceof StaticCall && (!$expr->class instanceof Name || !$expr->name instanceof Identifier))
			|| ($expr instanceof FuncCall && !$expr->name instanceof Name)
			|| (!$expr instanceof MethodCall && !$expr instanceof NullsafeMethodCall && !$expr instanceof StaticCall
				&& !$expr instanceof FuncCall)
		) {
			return null;
		}

		$type = $this->isReceiver($expr, $scope) ? $this->declaredReturn($expr, $scope) : null;

		return $type === null ? null : $this->heldType($expr, $type, $scope, fn (): ?LocalAnswer => $this->tracedRead(
			FormShapes::RESULT,
			$expr->getStartFilePos(),
			$scope,
		));
	}

	// Only a call a method or an offset is called on reads its result where it is made: the body's trace is asked for
	// no other call.
	private function isReceiver(CallLike $expr, Scope $scope): bool
	{
		$file = $scope->getFile();
		if (!isset($this->receiverCalls[$file])) {
			$calls = [];
			foreach ((new NodeFinder())->find(
				$this->parser->parseFile($file),
				static fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof NullsafeMethodCall
						|| $node instanceof ArrayDimFetch)
					&& $node->var instanceof CallLike,
			) as $node) {
				assert(
					$node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof ArrayDimFetch,
				);
				$calls[$node->var->getStartFilePos() . ':' . $node->var->getEndFilePos()] = true;
			}

			$this->receiverCalls[$file] = $calls;
		}

		return isset($this->receiverCalls[$file][$expr->getStartFilePos() . ':' . $expr->getEndFilePos()]);
	}

	// The type a first-party callee declares, as the variants of its signature give it: the call's own type is the one
	// this resolver gives, and asking the scope for it inside its resolution keeps the type without the trace's answer.
	// A method of a package is typed by the package's model (`addText()`, `addContainer()`).

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|FuncCall $expr
	 */
	private function declaredReturn(CallLike $expr, Scope $scope): ?Type
	{
		if ($expr instanceof FuncCall) {
			assert($expr->name instanceof Name);
			if (!$this->reflectionProvider->hasFunction($expr->name, $scope)) {
				return null;
			}

			$function = $this->reflectionProvider->getFunction($expr->name, $scope);
			$file = $function->getFileName();
			$variants = $function->getVariants();
		} else {
			assert($expr->name instanceof Identifier);
			if ($expr instanceof StaticCall) {
				assert($expr->class instanceof Name);
				$receiver = new ObjectType($scope->resolveName($expr->class));
			} else {
				$receiver = $scope->getType($expr->var);
			}

			$method = $scope->getMethodReflection($receiver, $expr->name->toString());
			if ($method === null) {
				return null;
			}

			$file = $method->getDeclaringClass()->getFileName();
			$variants = $method->getVariants();
		}

		if ($file === null || !$this->shapes->isFirstParty($file)) {
			return null;
		}

		$returns = [];
		foreach ($variants as $variant) {
			$returns[] = $variant->getReturnType();
		}

		return TypeCombinator::union(...$returns);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @param callable(): (LocalAnswer|null) $traced
	 */
	private function heldType(Expr $expr, Type $type, Scope $scope, callable $traced): ?Type
	{
		if (
			$type->getObjectClassNames() === []
			|| (!$this->container->isSuperTypeOf($type)->yes() && !$this->control->isSuperTypeOf($type)->yes())
		) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$this->guard->validate();
			$answer = $this->cache->trackDependencies($scope, $traced);
			$shape = $answer === null || !$answer->isCreated() ? null : $answer->getShape();
			$className = $shape === null ? null : $shape->getClassName();
			if ($shape === null || ReturnShapeSupport::isClassNameUnresolved($className)) {
				return null;
			}

			$control = $answer->getControl();
			if ($control !== null) {
				$held = FormShapeProjector::offset($shape, $control);

				return $held instanceof FormControlType && $type->isSuperTypeOf($held)->yes() ? $held : null;
			}

			if (!$this->container->isSuperTypeOf($type)->yes()) {
				return null;
			}

			if ($this->catalog->replicatorMetaForContainerType($type) === null) {
				return new FormShapeType($className, $shape, false, true);
			}

			// A replicator's offsets are rows its own children do not list: the row its parent builds, open where the row
			// factory is not resolved.
			$rows = $answer->getRows();

			return $rows === null
				|| !FormShapeProjector::isRowShape($rows)
				|| !$type->isSuperTypeOf(new ObjectType($className))->yes()
				? null
				: new FormReplicatorType($className, (string) $rows->getClassName(), $rows, $shape, true);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	private function tracedLocal(Variable $expr, string $name, Scope $scope): ?LocalAnswer
	{
		$function = $scope->getFunction();
		if ($function !== null) {
			foreach ($function->getVariants()[0]->getParameters() as $parameter) {
				if ($parameter->getName() === $name) {
					return null;
				}
			}
		}

		return $this->tracedRead($name, $expr->getStartFilePos(), $scope);
	}

	private function tracedRead(string $name, int $at, Scope $scope): ?LocalAnswer
	{
		if (!$scope->isInClass()) {
			$function = $scope->getFunction();

			return $this->replayed(
				$function === null
					? $this->shapes->script($scope->getFile(), $name, $at)
					: $this->shapes->functionLocal($scope->getFile(), $function->getName(), $name, $at),
			);
		}

		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if ($class->isAnonymous() || !$function instanceof MethodReflection) {
			return null;
		}

		return $this->replayed($this->shapes->local($class->getName(), $function->getName(), $name, $at));
	}

	// The object at the read is taken where the body created it or a container it created holds it (an object read
	// through a local alias of a component is the component's, which the local's own type carries).
	private function replayed(LocalAnswer $answer): LocalAnswer
	{
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer;
	}

	// PHPStan 2.3 resolves a variable's carrier outside Scope::getType(), while the analyzer's own
	// getType() of that variable inside the resolution caches the uncarried type in the scope, so
	// a receiver read through the scope can miss the carrier.

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function receiverType(Expr $var, Scope $scope): Type
	{
		return ($var instanceof Variable ? $this->variableType($var, $scope) : null) ?? $scope->getType($var);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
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

			$strings = $scope->getType($expr->dim)->getConstantStrings();
			if (!$baseType instanceof FormShapeType) {
				return count($strings) === 1
					&& $baseType->getObjectClassNames() !== []
					&& $this->container->isSuperTypeOf($baseType)->yes()
					&& $this->catalog->replicatorMetaForContainerType($baseType) === null
					? $this->visible->typeOf($expr, $expr->var, $strings[0]->getValue(), $baseType, $scope)
					: null;
			}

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

				// A name an open shape does not know is what the add that certainly made it exist added, else any component,
				// as Nette's offsetGet() declares it.
				$shape = $baseType->getFormShape();
				$name = $strings[0]->getValue();
				$known = isset($shape->getSlots()[$name])
					|| isset($shape->getContainers()[$name])
					|| isset($shape->getReplicators()[$name])
					|| isset($shape->getComponentTypes()[$name]);

				$open = $shape->getUnknown()->hasUnknown() || $shape->getUnknown()->hasNameUnknown();

				return ($type instanceof MixedType && !$known && $open) || $type instanceof ErrorType
					? $this->visible->typeOf($expr, $expr->var, $name, $baseType, $scope)
						?? new ObjectType(IComponent::class)
					: $type;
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

	/**
	 * @param Scope&DependencyTracker $scope
	 */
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

	/**
	 * @param Scope&DependencyTracker $scope
	 */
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

	/**
	 * @param Scope&DependencyTracker $scope
	 */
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
				$mapped = $base->getFormShape()->getMappedType();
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
