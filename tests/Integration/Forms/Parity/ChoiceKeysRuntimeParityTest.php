<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Controls\MultiChoiceControl;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ConstantTypeHelper;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParitySubmittedForm;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\ChoiceKeysAsNetteReadsThem;
use function array_keys;
use function in_array;
use function sprintf;
use function var_export;

/**
 * What a choice control reads on the installed nette/forms once validated: a value of the type the analysis gives it.
 */
final class ChoiceKeysRuntimeParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const SUBMITTED = ['', '0', '1', '2', '5', '05', '6', 'a', 'b', 'c', 'g', 'n', 'x', 'old', 'zz'];

	public function testAValidValueIsOfTheReadType(): void
	{
		$types = self::getContainer()->getByType(TypeStringResolver::class);
		$expected = ChoiceKeysAsNetteReadsThem::TYPES;
		$read = [];
		foreach ([false, true] as $replaced) {
			foreach (self::SUBMITTED as $submitted) {
				foreach ($this->validValues($submitted, $replaced) as $name => $value) {
					self::assertArrayHasKey($name, $expected);
					self::assertTrue(
						$types->resolve($expected[$name])
							->isSuperTypeOf(ConstantTypeHelper::getTypeFromValue($value))
							->yes(),
						sprintf('%s reads %s', $name, var_export($value, true)),
					);
					if ($value !== null && $value !== [] && !in_array($value, $read[$name] ?? [], true)) {
						$read[$name][] = $value;
					}
				}
			}
		}

		unset($read['withoutItems']);
		self::assertCount(27, $read);
		self::assertSame(['', 5], $read['emptyKey']);
		self::assertSame([''], $read['emptyKeyOnly']);
		self::assertSame(['', 1], $read['prompt']);
		self::assertSame([0], $read['zero']);
		self::assertSame([5, '05'], $read['numeric']);
		self::assertSame([0, 1], $read['boolean']);
		self::assertSame([1, 'x'], $read['typedValuesAsKeys']);
		self::assertSame([1, 'b', 'c'], $read['groups']);
		self::assertSame(['c', 'g'], $read['arraysOfARadioList']);
		self::assertSame([5], $read['disabledItems']);
		self::assertSame([[''], [5]], $read['multi']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function validValues(string $submitted, bool $replaced): array
	{
		$names = array_keys(ChoiceKeysAsNetteReadsThem::TYPES);
		$form = new ParitySubmittedForm($this->httpData($names, $submitted, $replaced));
		(new ChoiceKeysAsNetteReadsThem())->build($form, $replaced);
		$form->validate();
		$values = [];
		foreach ($names as $name) {
			$control = $form[$name];
			if (!$control->hasErrors()) {
				$values[$name] = $control->getValue();
			}
		}

		return $values;
	}

	/**
	 * @param list<string> $names
	 * @return array<string, string|list<string>>
	 */
	private function httpData(array $names, string $submitted, bool $replaced): array
	{
		$form = new ParitySubmittedForm([]);
		(new ChoiceKeysAsNetteReadsThem())->build($form, $replaced);
		$data = [];
		foreach ($names as $name) {
			$data[$name] = $form[$name] instanceof MultiChoiceControl ? [$submitted] : $submitted;
		}

		return $data;
	}

}
