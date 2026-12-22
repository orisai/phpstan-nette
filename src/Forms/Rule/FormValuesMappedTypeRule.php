<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\FormValidatedTypeSpecifyingExtension;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Component\ValidatedContext;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\TipRuleError;
use PHPStan\Type\BooleanType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use function array_keys;
use function array_map;
use function array_merge;
use function count;
use function filter_var;
use function in_array;
use function is_int;
use function is_string;
use function ltrim;
use function sprintf;
use function version_compare;
use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_INT;

/**
 * Reports a mapping of form values into a custom type (`setMappedType(Dto::class)`, `getValues(Dto::class)`) that
 * cannot succeed: a class not instantiable, a field with no writable target, a value not fitting its target.
 *
 * @implements Rule<MethodCall>
 */
final class FormValuesMappedTypeRule implements Rule
{

	private const TRIGGER_METHODS = ['getValues', 'getUntrustedValues', 'getUnsafeValues', 'setMappedType'];

	private const MAPPED_TYPE_WRITE = 'orisai.nette.forms.mappedTypeWrite';

	private const VALIDATED = 'validated';

	private const UNVALIDATED = 'unvalidated';

	private bool $enabled;

	private ReflectionProvider $reflectionProvider;

	private ContainerModel $model;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ReflectionProvider $reflectionProvider,
		ContainerModel $model
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reflectionProvider = $reflectionProvider;
		$this->model = $model;
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		return $this->model->trackDependencies($scope, fn (): array => $this->processNodeUntracked($node, $scope));
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function processNodeUntracked(MethodCall $node, Scope $scope): array
	{
		if (!$this->enabled || !$node->name instanceof Identifier) {
			return [];
		}

		if (!in_array($node->name->toString(), self::TRIGGER_METHODS, true)) {
			return [];
		}

		if ($node->isPartialFunctionApplication()) {
			return []; // @codeCoverageIgnore PHPStan dispatches no partial application to a call rule
		}

		$args = $node->getArgs();
		$setMappedType = $node->name->toString() === 'setMappedType';
		if (count($args) < 1) {
			return $setMappedType ? [] : $this->mappedTypeValues($node, $scope);
		}

		$dtoClass = $this->mappedClass($scope->getType($args[0]->value));
		if ($dtoClass === null || !$this->reflectionProvider->hasClass($dtoClass)) {
			return [];
		}

		$shape = $this->model->resolveFormShapeFromExpression($node->var, $scope);
		if ($shape === null) {
			return [];
		}

		$shape = (new SubmitterContext($this->model))->shapeAt($shape, $node, $scope);
		$dto = $this->reflectionProvider->getClass($dtoClass);
		$errors = $this->validate($dto, $shape, $scope, self::VALIDATED);

		return $setMappedType || $this->isValidated($node, $scope)
			? $errors
			: array_merge($errors, $this->validate($dto, $shape, $scope, self::UNVALIDATED));
	}

	/**
	 * getValues() or getUntrustedValues() of a form mapped by setMappedType(), where the form may not be validated: the
	 * mapping itself is checked where setMappedType() is called.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function mappedTypeValues(MethodCall $node, Scope $scope): array
	{
		if ($node->name instanceof Identifier && $node->name->toString() === 'getUnsafeValues') {
			return [];
		}

		$shape = $this->model->resolveFormShapeFromExpression($node->var, $scope);
		$shape = $shape === null ? null : (new SubmitterContext($this->model))->shapeAt($shape, $node, $scope);
		$classes = $shape === null ? [] : $this->mappedClasses($shape);
		if ($shape === null || $classes === [] || $this->isValidated($node, $scope)) {
			return [];
		}

		$errors = [];
		foreach ($classes as $class) {
			$errors = array_merge($errors, $this->validate($class, $shape, $scope, self::UNVALIDATED));
		}

		return $errors;
	}

	/**
	 * @return list<ClassReflection> the known classes the values of the shape may be mapped to
	 */
	private function mappedClasses(FormShape $shape): array
	{
		$classes = [];
		foreach ($shape->getMappedTypes() as $class) {
			if ($class !== null && $this->reflectionProvider->hasClass($class)) {
				$classes[] = $this->reflectionProvider->getClass($class);
			}
		}

		return $classes;
	}

	private function isValidated(MethodCall $node, Scope $scope): bool
	{
		$receiver = $scope->getType($node->var);
		if ($scope->getType(FormValidatedTypeSpecifyingExtension::hasErrorsOf($node->var))->isFalse()->yes()) {
			return true;
		}

		return (new ValidatedContext($this->model))->isFilledGetValues(
			$receiver instanceof FormShapeType ? $receiver : null,
			$node,
			$scope,
		);
	}

	private function mappedClass(Type $argType): ?string
	{
		foreach ($argType->getClassStringObjectType()->getObjectClassNames() as $className) {
			$normalized = ltrim($className, '\\');

			return $normalized === ArrayHash::class || $normalized === stdClass::class
				? null
				: $normalized;
		}

		return null;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function validate(ClassReflection $dto, FormShape $shape, Scope $scope, string $mode): array
	{
		if ($mode === self::UNVALIDATED) {
			return $this->unvalidatedErrors($dto, $shape, $scope);
		}

		if ($dto->isInterface() || $dto->isAbstract()) {
			return [$this->error(
				sprintf('Form values cannot be mapped to %s.', $dto->getName()),
				'It is not instantiable.',
			)];
		}

		$valueSlots = [];
		foreach ($shape->getSlots() as $slotName => $slot) {
			if (!$slot->isOmitted()) {
				$valueSlots[] = (string) $slotName;
			}
		}

		$fieldNames = array_merge(
			$valueSlots,
			array_map('strval', array_keys($shape->getContainers())),
			array_map('strval', array_keys($shape->getReplicators())),
		);

		$constructor = $dto->hasConstructor() ? $dto->getConstructor() : null;
		$params = $constructor === null ? [] : $constructor->getVariants()[0]->getParameters();

		return $this->hasRequiredParameter($params)
			? $this->validateConstructorMapping($dto, $params, $shape, $fieldNames, $scope)
			: $this->validatePropertyMapping($dto, $shape, $fieldNames, $scope);
	}

	/**
	 * The writes a mapping outside a validated context fails while the validated values fit: a value the rules did not
	 * convert, an empty one, into the native type of the target.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function unvalidatedErrors(ClassReflection $dto, FormShape $shape, Scope $scope): array
	{
		if ($dto->isInterface() || $dto->isAbstract()) {
			return [];
		}

		$constructor = $dto->hasConstructor() ? $dto->getConstructor() : null;
		$params = $constructor === null ? [] : $constructor->getVariants()[0]->getParameters();
		$byConstructor = $this->hasRequiredParameter($params);
		$targets = [];
		if ($byConstructor) {
			foreach ($params as $param) {
				$targets[$param->getName()] = [
					$param->getNativeType(),
					'constructor parameter',
				];
			}
		}

		$errors = [];
		foreach ($shape->getSlots() as $key => $slot) {
			if ($slot->isOmitted() || $slot->isTypeOpaque()) {
				continue;
			}

			$name = (string) $key;

			if (!$byConstructor) {
				if (!$dto->hasInstanceProperty($name)) {
					continue;
				}

				$property = $dto->getInstanceProperty($name, $scope);
				if (!$property->isPublic() || !$property->isWritable()) {
					continue;
				}

				$targets[$name] = [$property->getNativeType(), 'property'];
			}

			if (!isset($targets[$name])) {
				continue;
			}

			[$native, $targetKind] = $targets[$name];
			$validated = $this->enumConverted($slot->getFilledValueType(), $native) ?? $slot->getFilledValueType();
			$unvalidated = $this->enumConverted($slot->getValueType(), $native) ?? $slot->getValueType();
			if (!$native->accepts($validated, true)->yes() || $native->accepts($unvalidated, true)->yes()) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'Mapping form values to %s may fail here: field %s has value type %s, which is not accepted by %s %s (%s).',
				$dto->getName(),
				$name,
				$unvalidated->describe(VerbosityLevel::precise()),
				$targetKind,
				$name,
				$native->describe(VerbosityLevel::precise()),
			))
				->identifier('orisai.nette.forms.possiblyMappedTypeWrite')
				->tip(
					'Outside a validated context Nette does not convert the value and an empty one stays as it is, so the typed write throws TypeError. Take the values as an array or ArrayHash instead (getValues(\'array\'), getValues()).',
				)
				->build();
		}

		foreach ($shape->getContainers() as $key => $child) {
			$name = (string) $key;
			$target = $byConstructor
				? ($targets[$name][0] ?? null)
				: ($dto->hasInstanceProperty($name) ? $dto->getInstanceProperty($name, $scope)->getNativeType() : null);
			$nested = $target !== null ? $this->singleCustomClass($target) : null;
			if ($nested !== null) {
				$errors = array_merge($errors, $this->unvalidatedErrors($nested, $child, $scope));
			}
		}

		return $errors;
	}

	/**
	 * @param list<string> $fieldNames
	 * @return list<IdentifierRuleError>
	 */
	private function validatePropertyMapping(
		ClassReflection $dto,
		FormShape $shape,
		array $fieldNames,
		Scope $scope
	): array
	{
		$errors = [];
		foreach ($fieldNames as $name) {
			if (!$dto->hasInstanceProperty($name)) {
				// A dynamic property is fine where the class permits it in the analysed phpVersion (#[AllowDynamicProperties],
				// __set(), any class below PHP 8.2), and deprecated from 8.2 otherwise.
				if (!$dto->allowsDynamicProperties()) {
					$errors[] = $this->error(sprintf(
						'Form field %s has no matching property on mapped type %s.',
						$name,
						$dto->getName(),
					));
				}

				continue;
			}

			$property = $dto->getInstanceProperty($name, $scope);
			if (!$property->isPublic()) {
				$errors[] = $this->error(sprintf(
					'Form field %s maps to non-public property %s::$%s, which Nette cannot write to.',
					$name,
					$dto->getName(),
					$name,
				));

				continue;
			}

			if (!$property->isWritable()) {
				$errors[] = $this->error(sprintf(
					'Form field %s maps to read-only property %s::$%s, which Nette cannot write after construction.',
					$name,
					$dto->getName(),
					$name,
				));

				continue;
			}

			$errors = array_merge(
				$errors,
				$this->fieldTypeErrors(
					$name,
					$property->getWritableType(),
					$property->getNativeType(),
					$shape,
					$scope,
					$dto->getName(),
					'property',
				),
			);
		}

		return array_merge($errors, $this->uninitializedPropertyErrors($dto, $shape, $fieldNames));
	}

	/**
	 * A typed property with no default the form has no field of is never initialized by the mapping; a field which may be
	 * missing is judged where the property is read.
	 *
	 * @param list<string> $fieldNames
	 * @return list<IdentifierRuleError>
	 */
	private function uninitializedPropertyErrors(ClassReflection $dto, FormShape $shape, array $fieldNames): array
	{
		$errors = [];
		foreach ($dto->getNativeReflection()->getProperties() as $property) {
			if (
				!$property->isPublic()
				|| $property->isStatic()
				|| !$property->hasType()
				|| $property->hasDefaultValue()
			) {
				continue;
			}

			if (
				in_array($property->getName(), $fieldNames, true)
				|| isset($shape->getSlots()[$property->getName()])
				|| $shape->getUnknown()->hasUnknown()
			) {
				continue;
			}

			$errors[] = $this->error(
				sprintf(
					'Mapped type %s has typed property $%s with no default, but the form has no matching field.',
					$dto->getName(),
					$property->getName(),
				),
				'The property is left uninitialized.',
			);
		}

		return $errors;
	}

	/**
	 * @param array<int, ExtendedParameterReflection> $params
	 * @param list<string> $fieldNames
	 * @return list<IdentifierRuleError>
	 */
	private function validateConstructorMapping(
		ClassReflection $dto,
		array $params,
		FormShape $shape,
		array $fieldNames,
		Scope $scope
	): array
	{
		$errors = [];
		$paramNames = [];
		foreach ($params as $param) {
			$paramNames[] = $param->getName();
			if (!$param->isOptional() && !in_array($param->getName(), $fieldNames, true)) {
				$errors[] = $this->error(sprintf(
					'Mapped type %s requires constructor parameter $%s, but the form has no matching field.',
					$dto->getName(),
					$param->getName(),
				));
			}

			if (in_array($param->getName(), $fieldNames, true)) {
				$errors = array_merge($errors, $this->fieldTypeErrors(
					$param->getName(),
					$param->getType(),
					$param->getNativeType(),
					$shape,
					$scope,
					$dto->getName(),
					'constructor parameter',
				));
			}
		}

		foreach ($fieldNames as $name) {
			if (!in_array($name, $paramNames, true)) {
				$errors[] = $this->error(sprintf(
					'Form field %s has no matching constructor parameter on mapped type %s (it would be passed as an unknown named argument).',
					$name,
					$dto->getName(),
				));
			}
		}

		return $errors;
	}

	/**
	 * The errors of a field mapped to a property or constructor-parameter target: a slot by value type, a container into a
	 * mapped target class recursively, as Nette writes it; a composite into a scalar target cannot be written.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function fieldTypeErrors(
		string $name,
		Type $targetType,
		Type $nativeType,
		FormShape $shape,
		Scope $scope,
		string $dtoName,
		string $targetKind
	): array
	{
		$isContainer = isset($shape->getContainers()[$name]);
		$isReplicator = isset($shape->getReplicators()[$name]);

		if ($isContainer || $isReplicator) {
			if ($isContainer) {
				$nested = $this->singleCustomClass($targetType);
				if ($nested !== null) {
					return $this->validate($nested, $shape->getContainers()[$name], $scope, self::VALIDATED);
				}
			}

			if ($this->isScalarTarget($targetType)) {
				return [$this->error(sprintf(
					'Form %s %s is a composite value, which cannot be written into scalar %s %s of mapped type %s (%s).',
					$isContainer ? 'container' : 'replicator',
					$name,
					$targetKind,
					$name,
					$dtoName,
					$targetType->describe(VerbosityLevel::precise()),
				))];
			}

			if ($isReplicator) {
				$inner = $shape->getReplicators()[$name]->getInner();
				$errors = [];
				foreach ($this->mappedClasses($inner) as $class) {
					$errors = array_merge($errors, $this->validate($class, $inner, $scope, self::VALIDATED));
				}

				return count($inner->getMappedTypes()) === 1
					? $errors
					: array_map(
						static fn (IdentifierRuleError $error): IdentifierRuleError => self::possible($error),
						$errors,
					);
			}

			return [];
		}

		$slot = $shape->getSlots()[$name] ?? null;
		if ($slot !== null && !$slot->isOmitted()) {
			$fieldType = $slot->isTypeOpaque() ? new MixedType() : $slot->getFilledValueType();
		} else {
			// @codeCoverageIgnoreStart every field name is a container's, a replicator's or a kept slot's
			$fieldType = FormValuesProjector::member($shape, $name, true);
			// @codeCoverageIgnoreEnd
		}

		$mismatch = $this->typeMismatch($name, $fieldType, $targetType, $nativeType, $dtoName, $targetKind);

		return $mismatch === null ? [] : [$mismatch];
	}

	private function singleCustomClass(Type $targetType): ?ClassReflection
	{
		$classes = TypeCombinator::removeNull($targetType)->getObjectClassNames();
		if (count($classes) !== 1) {
			return null;
		}

		$className = ltrim($classes[0], '\\');
		if (
			$className === ArrayHash::class
			|| $className === stdClass::class
			|| !$this->reflectionProvider->hasClass($className)
		) {
			return null;
		}

		return $this->reflectionProvider->getClass($className);
	}

	private function isScalarTarget(Type $targetType): bool
	{
		$scalar = new UnionType([new IntegerType(), new FloatType(), new StringType(), new BooleanType()]);

		return $scalar->isSuperTypeOf(TypeCombinator::removeNull($targetType))->yes();
	}

	/**
	 * Whether the value fails the write: Nette enforces only the native type, a value only the PHPDoc type forbids is
	 * written and the object holds it.
	 */
	private function typeMismatch(
		string $name,
		Type $fieldType,
		Type $targetType,
		Type $nativeType,
		string $dtoName,
		string $targetKind
	): ?IdentifierRuleError
	{
		if ($fieldType instanceof ErrorType || $fieldType instanceof MixedType) {
			return null;
		}

		$written = $this->enumConverted($fieldType, $targetType) ?? $fieldType;
		if ($targetType->accepts($written, true)->yes()) {
			return null;
		}

		if ($nativeType->accepts($written, true)->yes()) {
			return RuleErrorBuilder::message(sprintf(
				'Form field %s has value type %s, which the PHPDoc type of %s %s of mapped type %s (%s) does not allow.',
				$name,
				$fieldType->describe(VerbosityLevel::precise()),
				$targetKind,
				$name,
				$dtoName,
				$targetType->describe(VerbosityLevel::precise()),
			))
				->identifier('orisai.nette.forms.mappedTypePhpDocWrite')
				->tip(sprintf(
					'Nette checks only the native type %s: the mapped object would hold a value its PHPDoc type forbids.',
					$nativeType->describe(VerbosityLevel::precise()),
				))
				->build();
		}

		return $this->error(sprintf(
			'Form field %s has value type %s, which is not accepted by %s %s of mapped type %s (%s).',
			$name,
			$fieldType->describe(VerbosityLevel::precise()),
			$targetKind,
			$name,
			$dtoName,
			$targetType->describe(VerbosityLevel::precise()),
		));
	}

	/**
	 * The backed enum the target declares as its single type, as nette/forms 3.2.4+ Helpers::tryEnumConversion() converts
	 * the field value into it, where every non-null value the field can hold is a case; null passes through unconverted.
	 *
	 * @return Type|null null where the field does not convert
	 */
	private function enumConverted(Type $fieldType, Type $targetType): ?Type
	{
		$forms = NetteInstalledVersions::get()->getVersion('nette/forms');
		$classes = TypeCombinator::removeNull($targetType)->getObjectClassNames();
		if ($forms === null || version_compare($forms, '3.2.4', '<') || count($classes) !== 1) {
			return null;
		}

		$class = $this->reflectionProvider->hasClass($classes[0])
			? $this->reflectionProvider->getClass($classes[0])
			: null;
		if ($class === null || !$class->isBackedEnum()) {
			return null;
		}

		$cases = [];
		foreach ($class->getEnumCases() as $case) {
			$backing = $case->getBackingValueType();
			foreach ($backing !== null ? $backing->getConstantScalarValues() : [] as $value) {
				$cases[] = $value;
			}
		}

		$values = TypeCombinator::removeNull($fieldType);
		if ($cases === [] || !$values->isConstantScalarValue()->yes()) {
			return null;
		}

		$numericStrings = version_compare($forms, '3.2.10', '>=');
		foreach ($values->getConstantScalarValues() as $value) {
			$candidate = $numericStrings && is_string($value) && is_int($cases[0])
				? filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
				: $value;
			if (!in_array($candidate, $cases, true)) {
				return null;
			}
		}

		$enum = new ObjectType($class->getName());

		return TypeCombinator::containsNull($fieldType) ? TypeCombinator::addNull($enum) : $enum;
	}

	/**
	 * @param array<int, ExtendedParameterReflection> $params
	 */
	private function hasRequiredParameter(array $params): bool
	{
		foreach ($params as $param) {
			if (!$param->isOptional()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A finding of a class the rows are mapped to on some paths only.
	 */
	private static function possible(IdentifierRuleError $error): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($error->getMessage())
			->identifier($error->getIdentifier() === self::MAPPED_TYPE_WRITE
				? 'orisai.nette.forms.possiblyMappedTypeWrite'
				: $error->getIdentifier())
			->tip('The rows are mapped to this class on some paths only, or to one class of several.');
		if ($error instanceof TipRuleError) {
			$builder->addTip($error->getTip());
		}

		return $builder->build();
	}

	private function error(string $message, ?string $tip = null): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($message)
			->identifier(self::MAPPED_TYPE_WRITE);
		if ($tip !== null) {
			$builder->tip($tip);
		}

		return $builder->build();
	}

}
