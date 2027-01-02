<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form as NetteForm;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\FormValidatedTypeSpecifyingExtension;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Component\Subtypes;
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
use OriPhpstan\Nette\Support\NativeRead;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\ResolvingExpressions;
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
use function strtolower;

final class FormAccessExpressionTypeResolver implements ExpressionTypeResolverExtension
{

	private const NARROWED = 'narrowed';

	private const JUDGED = 'judged';

	private const JUDGED_LOOKUP = 'judged lookup';

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private Parser $parser;

	private ResolvingExpressions $resolving;

	private SubmitterContext $submitters;

	private FormShapes $shapes;

	private Subtypes $held;

	private ObjectType $container;

	private ObjectType $control;

	private ControlAnnotationValueTypeReader $catalog;

	private VisibleAdds $visible;

	private FormReadJudge $judge;

	private BodyReads $reads;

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
		ReflectionProvider $reflectionProvider,
		BodyReads $reads,
		OpenResolutions $resolutions
	)
	{
		$this->resolving = new ResolvingExpressions(self::class, $resolutions);
		$this->reads = $reads;
		$this->judge = $judge;
		$this->reflectionProvider = $reflectionProvider;
		$this->catalog = $catalogReader;
		$this->shapes = $shapes;
		$this->submitters = new SubmitterContext($model);
		// PHPStan builds type extensions before the reflection provider knows the analysed paths: validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->held = new Subtypes(NetteContainer::class, BaseControl::class);
		$this->container = new ObjectType(NetteContainer::class);
		$this->control = new ObjectType(BaseControl::class);
		$this->visible = $visible;
	}

	/**
	 * Whether the expression is inside an onSuccess callback, where getValues() projects the filled shape.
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

	/**
	 * Whether the expression is a value PHPStan keeps for a later read (an assigned value, an array item, a returned or
	 * yielded value), which carries the form's class alone, as the object may change through another name meanwhile.
	 */
	private function isStored(Expr $expr, Scope $scope): bool
	{
		$file = $scope->getFile();
		$this->readFile($file);

		return isset($this->storedValues[$file][$expr->getStartFilePos() . ':' . $expr->getEndFilePos()]);
	}

	/**
	 * Reads the stored values of the file and the calls whose result a method or an offset is called on.
	 */
	private function readFile(string $file): void
	{
		if (isset($this->storedValues[$file])) {
			return;
		}

		$stored = [];
		$receivers = [];
		(new NodeFinder())->find(
			$this->parser->parseFile($file),
			static function (Node $node) use (&$stored, &$receivers): bool {
				if (
					$node instanceof MethodCall
					|| $node instanceof NullsafeMethodCall
					|| $node instanceof ArrayDimFetch
				) {
					if ($node->var instanceof CallLike) {
						$receivers[$node->var->getStartFilePos() . ':' . $node->var->getEndFilePos()] = true;
					}
				} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof ArrowFunction) {
					self::markStored($node->expr, $stored);
				} elseif ($node instanceof ArrayItem || $node instanceof Yield_) {
					self::markStored($node->value, $stored);
				} elseif ($node instanceof Closure) {
					foreach ((new NodeFinder())->findInstanceOf($node->stmts, Return_::class) as $return) {
						self::markStored($return->expr, $stored);
					}
				}

				return false;
			},
		);
		$this->storedValues[$file] = $stored;
		$this->receiverCalls[$file] = $receivers;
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
		if ($judged && NativeRead::isAsked($scope)) {
			return NativeRead::type($expr, $scope);
		}

		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'getValue'
			&& NativeRead::isAsked($scope)
		) {
			return null;
		}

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
			if ($this->resolving->has($expr, $scope, self::NARROWED)) {
				return null;
			}

			$type = $this->cache->trackDependencies($scope, fn (): ?Type => $this->methodCallType($expr, $scope));

			return $type === null ? null : $this->narrowed($expr, $type, $scope);
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'values'
		) {
			return $this->valuesPropertyType($expr, $scope);
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'renderer'
		) {
			return $this->rendererPropertyType($expr, $scope);
		}

		return $expr instanceof CallLike ? $this->callResultType($expr, $scope) : null;
	}

	/**
	 * Whether FormShapeUnknownAccessRule's judge reports the read as certainly missing at the read, which types it as
	 * PHPStan's error type (null for `getComponent($name, false)`).
	 *
	 * @param ArrayDimFetch|MethodCall $expr
	 * @param Scope&DependencyTracker $scope
	 */
	private function certainlyMissing(Expr $expr, Scope $scope, bool $lookup = false): bool
	{
		$judged = $lookup ? self::JUDGED_LOOKUP : self::JUDGED;
		if ($this->resolving->has($expr, $scope, $judged)) {
			return false;
		}

		$this->resolving->add($expr, $scope, $judged);
		try {
			return $this->cache->trackDependencies(
				$scope,
				fn (): bool => ($lookup && $expr instanceof MethodCall
					? $this->judge->judgeLookup($expr, $scope)
					: $this->judge->judge($expr, $scope))->isCertain()
					|| (!$lookup && $expr instanceof ArrayDimFetch && $this->judge->judgeCheckedHop($expr, $scope)),
			);
		} finally {
			$this->resolving->remove($expr, $scope, $judged);
		}
	}

	/**
	 * Intersects the answer with the type a condition specified for the expression, which PHPStan asks only after the
	 * extension.
	 */
	private function narrowed(Expr $expr, Type $type, Scope $scope): Type
	{
		if (!$scope->hasExpressionType($expr)->yes()) {
			return $type;
		}

		$this->resolving->add($expr, $scope, self::NARROWED);
		try {
			$narrowed = TypeCombinator::intersect($type, $scope->getType($expr));
		} finally {
			$this->resolving->remove($expr, $scope, self::NARROWED);
		}

		return $narrowed instanceof NeverType ? $type : $narrowed;
	}

	/**
	 * The type of a local the trace holds a form in at the read: one the body created and no container holds, on every
	 * path reaching the read.
	 *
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

	/**
	 * The object a call gives where the body reads it (`$this->create()['x']`), as the body's trace holds the call's
	 * result.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	private function callResultType(CallLike $expr, Scope $scope): ?Type
	{
		if (
			$expr->isPartialFunctionApplication()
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

		return $type === null ? null : $this->heldType($expr, $type, $scope, fn (): ?LocalAnswer => $this->reads->read(
			FormShapes::RESULT,
			$expr->getEndFilePos(),
			$scope,
		));
	}

	/**
	 * Whether a method or an offset is called on the call's result, the only calls the body's trace is asked for.
	 */
	private function isReceiver(CallLike $expr, Scope $scope): bool
	{
		$file = $scope->getFile();
		$this->readFile($file);

		return isset($this->receiverCalls[$file][$expr->getStartFilePos() . ':' . $expr->getEndFilePos()]);
	}

	/**
	 * The type a first-party callee declares, from its signature's variants, never from the scope, which would cache
	 * the call's type without the trace's answer.
	 *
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
			!$this->held->areNamedBy($type)
			|| (!$this->container->isSuperTypeOf($type)->yes() && !$this->control->isSuperTypeOf($type)->yes())
		) {
			return null;
		}

		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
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
				return new FormShapeType(self::narrowerClass($className, $type), $shape, false, true);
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
			$this->resolving->remove($expr, $scope);
		}
	}

	/**
	 * The class of the trace's answer, or the scope's where that is a subclass of it (a read an `instanceof` narrows).
	 */
	private static function narrowerClass(string $className, Type $type): string
	{
		$classNames = $type->getObjectClassNames();

		return count($classNames) === 1
			&& (new ObjectType(ltrim($className, '\\')))->isSuperTypeOf(new ObjectType($classNames[0]))->yes()
			? $classNames[0]
			: $className;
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

		return $this->reads->read($name, $expr->getStartFilePos(), $scope);
	}

	/**
	 * The receiver's type, for a variable the trace's before the scope's: the scope can hold the type without its carrier.
	 *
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
		$dim = $expr->dim;
		if ($dim === null) {
			return null;
		}

		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			$baseType = $this->receiverType($expr->var, $scope);
			if ($baseType instanceof FormReplicatorType) {
				return $baseType->getOffsetValueType($scope->getType($dim));
			}

			$strings = ComponentPath::offsetNames($scope->getType($dim));
			if (!$baseType instanceof FormShapeType) {
				return count($strings) === 1
					&& $baseType->getObjectClassNames() !== []
					&& $this->container->isSuperTypeOf($baseType)->yes()
					&& $this->catalog->replicatorMetaForContainerType($baseType) === null
					? $this->visible->typeOf($expr, $expr->var, $strings[0], $baseType, $scope)
					: null;
			}

			if ($strings === []) {
				return null;
			}

			// Nette splits a name on IComponent::NameSeparator, so `['rep-addNode']` is the lookup `['rep']['addNode']`.
			if (count($strings) === 1) {
				$type = FormShapeProjector::offsetPath($baseType->getFormShape(), ComponentPath::split($strings[0]));

				// A name an open shape does not know is what the add that certainly made it exist added, else any component,
				// as Nette's offsetGet() declares it.
				$shape = $baseType->getFormShape();
				$name = $strings[0];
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
				$type = FormShapeProjector::offsetPath($baseType->getFormShape(), ComponentPath::split($string));
				if ($type === null || $type instanceof ErrorType || $type instanceof MixedType) {
					return null;
				}

				$types[] = $type;
			}

			return TypeCombinator::union(...$types);
		} finally {
			$this->resolving->remove($expr, $scope);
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

		return null; // @codeCoverageIgnore answered() asks only for getValue() and the getValues() family
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function getValueType(MethodCall $expr, Scope $scope): ?Type
	{
		if (count($expr->getArgs()) !== 0) {
			return null;
		}

		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			$receiver = $this->receiverType($expr->var, $scope);
			if (!$receiver instanceof FormControlType) {
				return null;
			}

			return $receiver->getFormGetValueType();
		} finally {
			$this->resolving->remove($expr, $scope);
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

		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			$hasArg = count($args) === 1 && !$scope->getType($args[0]->value)->isNull()->yes();
			$argType = $hasArg ? $scope->getType($args[0]->value) : null;

			$base = $this->receiverType($expr->var, $scope);
			if (!$base instanceof FormShapeType) {
				return null;
			}

			$filled = $base->isValidated()
				|| $this->isValidatedContext($expr, $scope)
				|| $scope->getType(FormValidatedTypeSpecifyingExtension::hasErrorsOf($expr->var))->isFalse()->yes();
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
				$mapped = $base->getFormShape();

				return FormValuesProjector::mapped(
					$mapped,
					static fn (string $class): Type => new FormMappedValuesType($class, $mapped),
					static fn (): Type => FormValuesProjector::projectObject($shape, ArrayHash::class, $filled),
				);
			}

			return FormValuesProjector::projectObject($shape, ArrayHash::class, $filled);
		} finally {
			$this->resolving->remove($expr, $scope);
		}
	}

	/**
	 * The type of getValues($class): a universal crate (ArrayHash, stdClass) filled with the form's values shape, a
	 * mapped DTO carrying the shape, or the bare class when the class-string names no single class.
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

	/**
	 * Types `$form->values` as the getValues() call SmartObject reads it through.
	 */
	private function valuesPropertyType(PropertyFetch $expr, Scope $scope): ?Type
	{
		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf($scope->getType($expr->var))->yes()) {
				return null;
			}

			return $scope->getType(new MethodCall($expr->var, new Identifier('getValues'), [], $expr->getAttributes()));
		} finally {
			$this->resolving->remove($expr, $scope);
		}
	}

	/**
	 * Types `$form->renderer` as the getRenderer() call SmartObject reads it through.
	 */
	private function rendererPropertyType(PropertyFetch $expr, Scope $scope): ?Type
	{
		if ($scope->hasExpressionType($expr)->yes() || $this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			$receiver = $scope->getType($expr->var);
			if (
				!(new ObjectType(NetteForm::class))->isSuperTypeOf($receiver)->yes()
				|| !$receiver->hasInstanceProperty('renderer')->yes()
			) {
				return null;
			}

			foreach ($receiver->getObjectClassReflections() as $class) {
				if ($class->hasNativeProperty('renderer')) {
					return null;
				}
			}

			$declared = $receiver->getInstanceProperty('renderer', $scope)->getReadableType();
			$type = $scope->getType(
				new MethodCall($expr->var, new Identifier('getRenderer'), [], $expr->getAttributes()),
			);

			return $declared->isSuperTypeOf($type)->yes() ? $type : null;
		} finally {
			$this->resolving->remove($expr, $scope);
		}
	}

}
