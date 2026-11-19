<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\MultiChoiceControl;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\FormControlType;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function count;
use function in_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;

/**
 * @implements Rule<MethodCall>
 */
final class ChoicePartKeyRule implements Rule
{

	private bool $enabled;

	private ReflectionProvider $reflectionProvider;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ReflectionProvider $reflectionProvider)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->name instanceof Identifier
			|| !in_array($node->name->toLowerString(), ['getcontrolpart', 'getlabelpart'], true)
			|| $node->isPartialFunctionApplication()
			|| count($node->getArgs()) < 1
			|| !$this->reflectionProvider->getClass(ChoiceControl::class)->hasNativeMethod('getItem')
		) {
			return [];
		}

		$receiver = $scope->getType($node->var);
		if (!$receiver instanceof FormControlType) {
			return [];
		}

		$keys = $this->itemKeys($receiver);
		if ($keys === null) {
			return [];
		}

		$errors = [];
		foreach ($scope->getType($node->getArgs()[0]->value)->getConstantScalarValues() as $value) {
			$key = self::normalizedKey($value);
			if ($key === null || !$keys->isSuperTypeOf($key)->no()) {
				continue;
			}

			$field = $this->fieldName($node->var, $scope);
			$errors[] = RuleErrorBuilder::message(
				'Item ' . $key->describe(VerbosityLevel::value()) . ' does not exist in '
				. ($field === null ? 'the field' : "field '" . $field . "'") . ', ' . $node->name->toString() . '() throws.',
			)
				->identifier('orisai.nette.forms.unknownChoiceItem')
				->build();
		}

		return $errors;
	}

	private function itemKeys(FormControlType $receiver): ?Type
	{
		$valueType = $receiver->getFormGetValueType();
		if ((new ObjectType(MultiChoiceControl::class))->isSuperTypeOf($receiver)->yes()) {
			return $valueType->isIterable()->yes() ? $valueType->getIterableValueType() : null;
		}

		if ((new ObjectType(ChoiceControl::class))->isSuperTypeOf($receiver)->yes()) {
			return TypeCombinator::removeNull($valueType);
		}

		return null;
	}

	/**
	 * @param mixed $value
	 */
	private static function normalizedKey($value): ?Type
	{
		if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
			return null;
		}

		// ChoiceControl::getItem(): key([(string) $key => null])
		return (new ConstantStringType((string) $value))->toArrayKey();
	}

	private function fieldName(Node\Expr $expr, Scope $scope): ?string
	{
		if (!$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		$strings = $scope->getType($expr->dim)->getConstantStrings();

		return count($strings) === 1 ? $strings[0]->getValue() : null;
	}

}
