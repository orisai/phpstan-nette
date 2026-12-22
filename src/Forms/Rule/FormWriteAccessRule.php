<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Analyzer\WrittenValues;
use OriPhpstan\Nette\Forms\Catalog\ChoiceKeys;
use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Type\FormControlType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use function array_keys;
use function array_map;
use function count;
use function implode;
use function in_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function sprintf;

/**
 * @implements Rule<MethodCall>
 */
final class FormWriteAccessRule implements Rule
{

	private const TEXT_READ_TYPES = [
		'text' => [],
		'hidden' => [],
		'integer' => ['int'],
		'float' => ['float'],
	];

	private const BUTTON = 'button';

	private const CHAINED_ADD_SPECS = [
		'addText' => 'text',
		'addPassword' => 'text',
		'addEmail' => 'text',
		'addTextArea' => 'text',
		'addInteger' => 'integer',
		'addFloat' => 'float',
		'addHidden' => 'hidden',
		'addCheckbox' => 'checkbox',
		'addColor' => 'color',
		'addDate' => 'datetime',
		'addTime' => 'datetime',
		'addDateTime' => 'datetime',
	];

	private bool $enabled;

	private TypeStringResolver $typeStringResolver;

	private ReflectionProvider $reflectionProvider;

	private ?ControlAcceptedTypeResolver $resolver = null;

	private ContainerModel $model;

	private ControlAnnotationValueTypeReader $catalog;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		TypeStringResolver $typeStringResolver,
		ReflectionProvider $reflectionProvider,
		ContainerModel $model,
		ControlAnnotationValueTypeReader $catalog
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->model = $model;
		$this->catalog = $catalog;
		$this->typeStringResolver = $typeStringResolver;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	private function resolver(): ControlAcceptedTypeResolver
	{
		return $this->resolver ??= new ControlAcceptedTypeResolver(
			ControlAcceptedTypeResolver::scalarChoice($this->reflectionProvider),
			$this->typeStringResolver,
		);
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
		if (!$this->enabled) {
			return [];
		}

		if (!$node->name instanceof Identifier) {
			return [];
		}

		if ($node->isPartialFunctionApplication()) {
			return []; // @codeCoverageIgnore PHPStan dispatches no partial application to a call rule
		}

		$method = $node->name->toString();

		if (
			in_array($method, ['setValue', 'setDefaultValue'], true)
			|| ($method === 'setFixedValue' && $this->isFixedValueOfNette($node, $scope))
		) {
			return $this->processSetValue($node, $scope);
		}

		if (in_array($method, ['setValues', 'setDefaults'], true)) {
			return $this->processSetValues($node, $scope);
		}

		return [];
	}

	/**
	 * Whether the call is setFixedValue() of nette/forms, which 3.3.2 writes through setValue().
	 */
	private function isFixedValueOfNette(MethodCall $node, Scope $scope): bool
	{
		$receiver = $scope->getType($node->var);

		return $receiver->hasMethod('setFixedValue')->yes()
			&& $receiver->getMethod('setFixedValue', $scope)->getDeclaringClass()->getName() === BaseControl::class;
	}

	/** @return list<IdentifierRuleError> */
	private function processSetValue(MethodCall $node, Scope $scope): array
	{
		$args = $node->getArgs();
		if (count($args) !== 1) {
			return [];
		}

		$receiver = $scope->getType($node->var);
		$chained = $receiver instanceof FormControlType ? null : $this->chainedAdd($node->var, $scope);
		if ($chained !== null) {
			[$name, $spec, $class] = $chained;
			$readType = null;
		} elseif ($receiver instanceof FormControlType) {
			$name = $this->offsetName($node->var, $scope);
			$spec = $receiver->getFormAcceptedSetSpec();
			$class = $receiver->getClassName();
			$readType = $receiver->getFormGetValueType();
		} else {
			return [];
		}

		if ($name === null || $spec === null) {
			return [];
		}

		if ($this->resolver()->isNoOp($spec)) {
			return [
				RuleErrorBuilder::message(
					sprintf(
						"%s() on upload field '%s' has no effect.",
						$node->name instanceof Identifier && $node->name->toString() === 'setFixedValue' ? 'setFixedValue' : 'setValue',
						$name,
					),
				)
					->identifier('orisai.nette.forms.writeNoEffect')
					->line($node->getStartLine())
					->build(),
			];
		}

		return $this->writeErrors(
			$name,
			$class,
			$spec,
			$readType,
			$scope->getType($args[0]->value),
			$node->name instanceof Identifier ? $node->name->toString() : 'setValue',
			$node->getStartLine(),
		);
	}

	/**
	 * What Nette does with a value written into a control: it throws for a type the control does not accept and for a
	 * choice key the control has no item of, and keeps a scalar written into a text control as it is.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function writeErrors(
		string $name,
		string $class,
		string $spec,
		?Type $readType,
		Type $written,
		string $method,
		int $line,
		bool $maybe = false
	): array
	{
		$field = "Form field '" . $name . "' (" . $class . ')';
		$accepts = $this->resolver()->accepted($spec, false)->accepts($written, true);
		if ($maybe && $accepts->no()) {
			$accepts = TrinaryLogic::createMaybe();
		}

		if (!$accepts->yes()) {
			return [
				RuleErrorBuilder::message(
					$field . ' accepts ' . $this->resolver()->acceptedLabel($spec) . ', '
					. $this->describeGiven($written) . ' given' . ($accepts->no() ? '.' : ', which it may not accept.'),
				)
					->identifier(
						$accepts->no() ? 'orisai.nette.forms.writeType' : 'orisai.nette.forms.possiblyWriteType',
					)
					->line($line)
					->build(),
			];
		}

		$kind = ControlAcceptedTypeResolver::kind($spec);
		if ($kind === 'choice' || $kind === 'multichoice') {
			$readType ??= new MixedType();
			$keys = $kind === 'choice' ? TypeCombinator::removeNull($readType) : $readType->getIterableValueType();
			$values = $kind === 'multichoice' && $written->isIterable()->yes()
				? $written->getIterableValueType()
				: $written;
			foreach (TypeCombinator::removeNull($values)->getConstantScalarValues() as $value) {
				if (!is_string($value) && !is_int($value) && !is_bool($value) && !is_float($value)) {
					continue; // @codeCoverageIgnore removeNull() leaves only string, int, float and bool constants
				}

				$key = (new ConstantStringType((string) $value))->toArrayKey();
				if ($keys->getConstantScalarValues() === [] || !$keys->isSuperTypeOf($key)->no()) {
					continue;
				}

				$certain = !$maybe && $this->noKey($keys, $written, $kind === 'multichoice') !== null;

				return [
					RuleErrorBuilder::message(sprintf(
						'%s has no item %s, %s() %s.',
						$field,
						$key->describe(VerbosityLevel::value()),
						$method,
						$certain ? 'throws' : 'may throw',
					))
						->identifier($certain ? 'orisai.nette.forms.writeType' : 'orisai.nette.forms.possiblyWriteType')
						->tip(
							'Nette checks a written choice against the items unless checkDefaultValue(false) is called.',
						)
						->line($line)
						->build(),
				];
			}

			return $this->tagErrors(
				$field,
				$class,
				$written,
				$kind === 'multichoice',
				TypeCombinator::removeNull($values),
				$method,
				$line,
				$maybe,
			);
		}

		$read = self::TEXT_READ_TYPES[$spec] ?? ($spec === self::BUTTON ? [] : null);
		if ($read === null) {
			return [];
		}

		$readBack = TypeCombinator::removeNull($written);
		$fits = TypeCombinator::union(new StringType(), ...array_map(
			static fn (string $type): Type => $type === 'int' ? new IntegerType() : new FloatType(),
			$read,
		))->isSuperTypeOf($readBack);
		if ($fits->yes() || $readBack instanceof NeverType) {
			return [];
		}

		if ($maybe) {
			$fits = TrinaryLogic::createMaybe();
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'%s reads %s back as written, %s.',
				$field,
				$readBack->describe(VerbosityLevel::typeOnly()),
				$fits->no() ? 'which its read type does not allow' : 'which its read type may not allow',
			))
				->identifier(
					$fits->no() ? 'orisai.nette.forms.writeWiderThanRead' : 'orisai.nette.forms.possiblyWriteWiderThanRead',
				)
				->tip(
					$spec === self::BUTTON
						? 'Nette keeps a value written into a button as it is until a submission replaces it, so getValue() returns it instead of a string or null.'
						: 'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.',
				)
				->line($line)
				->build(),
		];
	}

	/**
	 * A value written into a choice control, whatever items it has, that no key of its class's choice tag can be.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function tagErrors(
		string $field,
		string $class,
		Type $written,
		bool $multi,
		Type $values,
		string $method,
		int $line,
		bool $maybe
	): array
	{
		$choice = $this->catalog->choiceModelForClass($class);
		if ($choice === null || $values instanceof NeverType || $values instanceof MixedType) {
			return [];
		}

		$isKey = ChoiceKeys::isKey($choice->getElementType(), $values);
		if ($isKey->yes()) {
			return [];
		}

		$noKey = $this->noKey($choice->getElementType(), $written, $multi);
		$certain = $noKey !== null && !$maybe;

		return [
			RuleErrorBuilder::message(sprintf(
				'%s takes keys %s, %s %s, %s() %s.',
				$field,
				$choice->getElementType()->describe(VerbosityLevel::value()),
				($noKey ?? $values)->describe(VerbosityLevel::value()),
				$noKey !== null || $isKey->no() ? 'is none of them' : 'may be none of them',
				$method,
				$certain ? 'throws' : 'may throw',
			))
				->identifier($certain ? 'orisai.nette.forms.writeType' : 'orisai.nette.forms.possiblyWriteType')
				->tip(
					'The keys are those of @orisai-nette-form-choice. Nette checks a written choice against the items unless checkDefaultValue(false) is called.',
				)
				->line($line)
				->build(),
		];
	}

	/**
	 * The written value, or the element of a written list, that is certainly none of the keys.
	 */
	private function noKey(Type $keys, Type $written, bool $multi): ?Type
	{
		if (!$multi || !$written->isIterable()->yes()) {
			return !TypeCombinator::containsNull($written) && ChoiceKeys::isKey(
				$keys,
				$written,
			)->no() ? $written : null;
		}

		$arrays = $written->getConstantArrays();
		if (count($arrays) !== 1) {
			$value = $written->getIterableValueType();

			return $written->isIterableAtLeastOnce()->yes() && ChoiceKeys::isKey($keys, $value)->no() ? $value : null;
		}

		foreach ($arrays[0]->getValueTypes() as $i => $value) {
			if (!$arrays[0]->isOptionalKey($i) && ChoiceKeys::isKey($keys, $value)->no()) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * The control a chained add creates, as in `$form->addText('name')->setDefaultValue(…)`.
	 *
	 * @return array{string, string, string}|null the name, the accepted spec and the class of the control
	 */
	private function chainedAdd(Node\Expr $expr, Scope $scope): ?array
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
			|| !isset(self::CHAINED_ADD_SPECS[$expr->name->toString()])
			|| !(new ObjectType(NetteContainer::class))->isSuperTypeOf($scope->getType($expr->var))->yes()
		) {
			return null;
		}

		$names = $scope->getType(
			$expr->getArgs()[0]->value ?? new Node\Expr\ConstFetch(new Node\Name('null')),
		)->getConstantStrings();
		$classes = $scope->getType($expr)->getObjectClassNames();
		if (count($names) !== 1 || count($classes) !== 1) {
			return null;
		}

		return [$names[0]->getValue(), self::CHAINED_ADD_SPECS[$expr->name->toString()], $classes[0]];
	}

	/** @return list<IdentifierRuleError> */
	private function processSetValues(MethodCall $node, Scope $scope): array
	{
		$args = $node->getArgs();
		if (count($args) < 1) {
			return [];
		}

		$base = $scope->getType($node->var);
		$shape = $base instanceof FormShapeType
			? $base->getFormShape()
			: $this->model->resolveFormShapeFromExpression($node->var, $scope);
		if ($shape === null) {
			return [];
		}

		$argType = $scope->getType($args[0]->value);
		$method = $node->name instanceof Identifier ? $node->name->toString() : 'setValues';
		if ($argType->isObject()->yes() && !$argType->isIterable()->yes()) {
			$argType = $this->publicProperties($argType, $shape, $scope) ?? $argType;
		}

		if (
			!$argType->isArray()->yes()
			&& !$argType->isObject()->yes()
			&& !$argType->isIterable()->yes()
			&& !$argType->isConstantArray()->yes()
		) {
			return [
				RuleErrorBuilder::message(
					'Form values must be an array or Traversable, '
					. $argType->describe(VerbosityLevel::typeOnly()) . ' given.',
				)
					->identifier('orisai.nette.forms.writeType')
					->line($node->getStartLine())
					->build(),
			];
		}

		$errors = [];
		$arrays = $argType->getConstantArrays();
		if ($arrays === []) {
			$this->checkUnknownStructure($shape, $argType, $node, $method, $errors);

			return $errors;
		}

		foreach ($arrays as $array) {
			$this->checkShape($shape, $array, $node, $errors, count($arrays) > 1, $args[0]->value);
		}

		return $errors;
	}

	/**
	 * The public properties of an object, as the array `(array)` casts it to: those of its class, or of a `stdClass` the
	 * properties the type proves for the names of the form.
	 */
	private function publicProperties(Type $type, FormShape $shape, Scope $scope): ?Type
	{
		$classes = $type->getObjectClassReflections();
		if (count($classes) !== 1 || $classes[0]->getName() === ArrayHash::class) {
			return null;
		}

		$builder = ConstantArrayTypeBuilder::createEmpty();
		if ($classes[0]->getName() === stdClass::class) {
			$found = false;
			foreach (array_keys($shape->getSlots() + $shape->getContainers()) as $key) {
				$name = (string) $key;
				$has = $type->hasInstanceProperty($name);
				if ($has->yes()) {
					$found = true;
					$builder->setOffsetValueType(
						new ConstantStringType($name),
						$type->getInstanceProperty($name, $scope)->getReadableType(),
					);
				}
			}

			return $found ? $builder->getArray() : null;
		}

		foreach ($classes[0]->getNativeReflection()->getProperties() as $property) {
			if (!$property->isPublic() || $property->isStatic()) {
				continue;
			}

			$builder->setOffsetValueType(
				new ConstantStringType($property->getName()),
				$classes[0]->getInstanceProperty($property->getName(), $scope)->getReadableType(),
			);
		}

		return $builder->getArray();
	}

	/**
	 * The values are written as a closed array shape of the form's fields, every key optional and typed by what its control
	 * accepts; values whose keys the analysis does not know never prove that shape, whatever their value type.
	 *
	 * @param list<IdentifierRuleError> $errors
	 */
	private function checkUnknownStructure(
		FormShape $shape,
		Type $values,
		MethodCall $node,
		string $method,
		array &$errors
	): void
	{
		$errors[] = RuleErrorBuilder::message(sprintf(
			'%s() writes values of unknown structure (%s) into the form.',
			$method,
			$values->describe(VerbosityLevel::typeOnly()),
		))
			->identifier('orisai.nette.forms.writeUnknownValues')
			->tip(sprintf(
				'The form takes %s, each key given explicitly. Write an array whose keys and value types the analysis knows.',
				$this->expectedShape($shape),
			))
			->line($node->getStartLine())
			->build();
	}

	private function expectedShape(FormShape $shape): string
	{
		$parts = [];
		foreach ($shape->getSlots() as $slot) {
			$spec = $slot->getAcceptedSetSpec();
			if ($spec === null || $spec === self::BUTTON || $this->resolver()->isNoOp($spec)) {
				continue;
			}

			$parts[] = $slot->getName() . '?: ' . $this->resolver()->accepted($spec, false)->describe(
				VerbosityLevel::typeOnly(),
			);
		}

		foreach ($shape->getContainers() as $name => $child) {
			$parts[] = $name . '?: ' . $this->expectedShape($child);
		}

		foreach (array_keys($shape->getReplicators()) as $name) {
			$parts[] = $name . '?: iterable';
		}

		return 'array{' . implode(', ', $parts) . ($shape->getUnknown()->hasUnknown() ? ', ...' : '') . '}';
	}

	/**
	 * @param list<IdentifierRuleError> $errors
	 */
	private function checkShape(
		FormShape $shape,
		Type $argType,
		MethodCall $node,
		array &$errors,
		bool $maybe = false,
		?Node\Expr $literal = null
	): void
	{
		$constantArrays = $argType->getConstantArrays();
		if (count($constantArrays) !== 1) {
			if ($constantArrays === [] && !$argType instanceof NeverType) {
				$this->checkUnknownStructure(
					$shape,
					$argType,
					$node,
					$node->name instanceof Identifier ? $node->name->toString() : 'setValues',
					$errors,
				);
			}

			return;
		}

		$constantArray = $constantArrays[0];
		$items = [];
		if ($literal instanceof Node\Expr\Array_) {
			foreach ($literal->items as $item) {
				if ($item->key instanceof Node\Scalar\String_) {
					$items[$item->key->value] = $item->value;
				}
			}
		}

		$keyTypes = $constantArray->getKeyTypes();
		$valueTypes = $constantArray->getValueTypes();

		$slots = $shape->getSlots();
		$containers = $shape->getContainers();

		foreach ($keyTypes as $i => $keyType) {
			$keyStrings = $keyType->getConstantStrings();
			if (count($keyStrings) !== 1) {
				continue;
			}

			$key = $keyStrings[0]->getValue();
			$valueType = $valueTypes[$i];

			$keyMaybe = $maybe || $constantArray->isOptionalKey($i);
			if (isset($containers[$key])) {
				$this->checkShape($containers[$key], $valueType, $node, $errors, $keyMaybe, $items[$key] ?? null);

				continue;
			}

			if (!isset($slots[$key])) {
				if (
					!isset($shape->getReplicators()[$key])
					&& !isset($shape->getComponentTypes()[$key])
					&& !$shape->getUnknown()->hasUnknown()
				) {
					$errors[] = RuleErrorBuilder::message(sprintf(
						"%s() writes key '%s', which names no control of the form.",
						$node->name instanceof Identifier ? $node->name->toString() : 'setValues',
						$key,
					))
						->identifier('orisai.nette.forms.writeUnknownKey')
						->tip('Nette ignores a key no control of the form has. Remove it, or add the control.')
						->line($node->getStartLine())
						->build();
				}

				continue;
			}

			$slot = $slots[$key];
			unset($written);
			$spec = $slot->getAcceptedSetSpec();
			if ($spec === null || $this->resolver()->isNoOp($spec)) {
				continue;
			}

			foreach ($this->writeErrors(
				$slot->getName(),
				$slot->getControlClass() ?? '\\mixed',
				$spec,
				$slot->getValueType(),
				$valueType,
				$node->name instanceof Identifier ? $node->name->toString() : 'setValues',
				$node->getStartLine(),
				$keyMaybe,
			) as $error) {
				$errors[] = $error;
				$written = true;
			}

			if (
				!isset($written)
				&& isset($items[$key])
				&& isset(self::TEXT_READ_TYPES[$spec])
				&& $node->var instanceof Node\Expr\Variable
				&& !WrittenValues::followed($items[$key])
			) {
				$errors[] = RuleErrorBuilder::message(sprintf(
					"Form field '%s' (%s) reads back any scalar the value written here may be, which its read type may not allow.",
					$slot->getName(),
					$slot->getControlClass() ?? '\\mixed',
				))
					->identifier('orisai.nette.forms.possiblyWriteWiderThanRead')
					->tip(
						'The value reads a local variable, which the form\'s shape does not follow, so the control reads any scalar outside a validated context. Write a literal or a typed property, or a string.',
					)
					->line($node->getStartLine())
					->build();
			}
		}
	}

	private function describeGiven(Type $type): string
	{
		$level = $type->isArray()->yes() ? VerbosityLevel::value() : VerbosityLevel::typeOnly();

		return $type->describe($level);
	}

	private function offsetName(Node\Expr $expr, Scope $scope): ?string
	{
		if (!$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		$names = ComponentPath::offsetNames($scope->getType($expr->dim));

		return count($names) === 1 ? $names[0] : null;
	}

}
