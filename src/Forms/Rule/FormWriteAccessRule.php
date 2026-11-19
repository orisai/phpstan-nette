<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Type\FormControlType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_map;
use function count;
use function in_array;
use function is_bool;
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

	private ControlAcceptedTypeResolver $resolver;

	public function __construct(ConfigurationGuard $guard, bool $enabled, TypeStringResolver $typeStringResolver)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->resolver = new ControlAcceptedTypeResolver($typeStringResolver);
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		if (!$node->name instanceof Identifier) {
			return [];
		}

		if ($node->isPartialFunctionApplication()) {
			return [];
		}

		$method = $node->name->toString();

		if (in_array($method, ['setValue', 'setDefaultValue'], true)) {
			return $this->processSetValue($node, $scope);
		}

		if (in_array($method, ['setValues', 'setDefaults'], true)) {
			return $this->processSetValues($node, $scope);
		}

		return [];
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

		if ($this->resolver->isNoOp($spec)) {
			return [
				RuleErrorBuilder::message(
					"setValue() on upload field '" . $name . "' has no effect.",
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
		int $line
	): array
	{
		$field = "Form field '" . $name . "' (" . $class . ')';
		$accepts = $this->resolver->accepted($spec, false)->accepts($written, true);
		if (!$accepts->yes()) {
			return [
				RuleErrorBuilder::message(
					$field . ' accepts ' . $this->resolver->acceptedLabel($spec) . ', '
					. $this->describeGiven($written) . ' given' . ($accepts->no() ? '.' : ', which it may not accept.'),
				)
					->identifier(
						$accepts->no() ? 'orisai.nette.forms.writeType' : 'orisai.nette.forms.possiblyWriteType',
					)
					->line($line)
					->build(),
			];
		}

		if (($spec === 'choice' || $spec === 'multichoice') && $readType !== null) {
			$keys = $spec === 'choice' ? TypeCombinator::removeNull($readType) : $readType->getIterableValueType();
			$values = $spec === 'multichoice' && $written->isIterable()->yes()
				? $written->getIterableValueType()
				: $written;
			foreach (TypeCombinator::removeNull($values)->getConstantScalarValues() as $value) {
				if (!is_string($value) && !is_int($value) && !is_bool($value)) {
					continue;
				}

				$key = (new ConstantStringType((string) $value))->toArrayKey();
				if ($keys->getConstantScalarValues() === [] || !$keys->isSuperTypeOf($key)->no()) {
					continue;
				}

				return [
					RuleErrorBuilder::message(sprintf(
						'%s has no item %s, %s() throws.',
						$field,
						$key->describe(VerbosityLevel::value()),
						$method,
					))
						->identifier('orisai.nette.forms.writeType')
						->tip(
							'Nette checks a written choice against the items unless checkDefaultValue(false) is called.',
						)
						->line($line)
						->build(),
				];
			}

			return [];
		}

		$read = self::TEXT_READ_TYPES[$spec] ?? null;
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
					'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.',
				)
				->line($line)
				->build(),
		];
	}

	/**
	 * `$form->addText('name')->setDefaultValue(…)`: the name, the accepted spec and the class of the control the add
	 * method creates.
	 *
	 * @return array{string, string, string}|null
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
		if (!$base instanceof FormShapeType) {
			return [];
		}

		$argType = $scope->getType($args[0]->value);

		if (
			$argType->isArray()->yes()
			|| $argType->isObject()->yes()
			|| $argType->isIterable()->yes()
		) {
			$errors = [];
			$this->checkShape($base->getFormShape(), $argType, $node, $errors);

			return $errors;
		}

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

	/**
	 * @param list<IdentifierRuleError> $errors
	 */
	private function checkShape(FormShape $shape, Type $argType, MethodCall $node, array &$errors): void
	{
		$constantArrays = $argType->getConstantArrays();
		if (count($constantArrays) !== 1) {
			return;
		}

		$constantArray = $constantArrays[0];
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

			if (isset($containers[$key])) {
				$this->checkShape($containers[$key], $valueType, $node, $errors);

				continue;
			}

			if (!isset($slots[$key])) {
				continue;
			}

			$slot = $slots[$key];
			$spec = $slot->getAcceptedSetSpec();
			if ($spec === null || $this->resolver->isNoOp($spec)) {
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
			) as $error) {
				$errors[] = $error;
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

		$strings = $scope->getType($expr->dim)->getConstantStrings();
		if (count($strings) !== 1) {
			return null;
		}

		return $strings[0]->getValue();
	}

}
