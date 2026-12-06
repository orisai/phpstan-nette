<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\RadioList;
use Nette\Forms\Controls\SelectBox;
use Nette\InvalidArgumentException;
use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityStringable;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sprintf;
use function var_export;

// The set a choice control accepts on the installed nette/forms: from 3.3.2 exactly the values ChoiceControl::setValue()
// does not throw for, below it the declared @param of setValue() (which Nette did not check).
final class ChoiceSetValueParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testGateFollowsTheInstalledRelease(): void
	{
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2'),
			ControlAcceptedTypeResolver::scalarChoice(self::createReflectionProvider()),
		);
	}

	public function testAcceptedSetIsWhatSetValueTakesFrom332(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')) {
			self::markTestSkipped('ChoiceControl::setValue() checks the written type from nette/forms 3.3.2');
		}

		$accepted = $this->resolver()->accepted('choice', false);
		$values = [null, '', 'b', '1', 1, 1.0, 1.5, true, false, new ParityStringable(), [], [1], new stdClass()];
		$checked = 0;
		foreach ([SelectBox::class, RadioList::class] as $class) {
			foreach ($values as $value) {
				$control = (new $class(null, [1 => 'one', 'b' => 'bee']))->checkDefaultValue(false);
				try {
					self::write($control, $value);
					$takes = true;
				} catch (InvalidArgumentException $e) {
					$takes = false;
				}

				self::assertSame(
					$takes,
					$accepted->accepts(ConstantTypeHelper::getTypeFromValue($value), true)->yes(),
					sprintf('%s::setValue(%s)', $class, var_export($value, true)),
				);
				$checked++;
			}
		}

		self::assertSame(26, $checked);
	}

	public function testAcceptedSetIsTheDeclaredParameterBelow332(): void
	{
		if (InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')) {
			self::markTestSkipped('ChoiceControl::setValue() declares no parameter type from nette/forms 3.3.2');
		}

		$declared = self::createReflectionProvider()
			->getClass(ChoiceControl::class)
			->getNativeMethod('setValue')
			->getVariants()[0]
			->getParameters()[0]
			->getType();

		self::assertSame(
			$declared->describe(VerbosityLevel::precise()),
			$this->resolver()->accepted('choice', false)->describe(VerbosityLevel::precise()),
		);
	}

	/**
	 * @param mixed $value
	 */
	private static function write(ChoiceControl $control, $value): void
	{
		// @phpstan-ignore method.internal
		$control->setValue($value);
	}

	private function resolver(): ControlAcceptedTypeResolver
	{
		return new ControlAcceptedTypeResolver(
			ControlAcceptedTypeResolver::scalarChoice(self::createReflectionProvider()),
		);
	}

}
