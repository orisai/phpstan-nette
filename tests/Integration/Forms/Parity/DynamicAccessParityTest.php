<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Error;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityDynamicAccess;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use const PHP_VERSION_ID;

/**
 * Reads of components and values by a computed name on the installed nette/forms and nette/component-model, which the
 * analysis types as IComponent and mixed.
 */
final class DynamicAccessParityTest extends BaseTestCase
{

	public function testAComponentReadByAComputedNameIsWhateverTheFormHolds(): void
	{
		$throws = InvalidArgumentException::class;
		self::assertSame(
			[
				'email' => self::four(TextInput::class),
				'address' => self::four(Container::class),
				'note' => self::four(TextArea::class),
				'missing' => "$throws, $throws, $throws, NULL",
			],
			ParityDynamicAccess::formComponentReads(),
		);
	}

	public function testAComponentReadByAComputedNameOnAControlBehavesTheSame(): void
	{
		$throws = InvalidArgumentException::class;
		self::assertSame(
			[
				'child' => self::four('anonymous control'),
				'missing' => "$throws, $throws, $throws, NULL",
			],
			ParityDynamicAccess::containerComponentReads(),
		);
	}

	public function testAValueReadByAComputedNameIsWhateverTheValuesHold(): void
	{
		$warns = (PHP_VERSION_ID >= 80_000 ? 'warning' : 'notice') . ' NULL';
		self::assertSame(
			[
				'name' => self::four('string'),
				'note' => self::four('string'),
				'box' => "$warns, $warns, $warns, " . Error::class,
				'missing' => self::four($warns),
			],
			ParityDynamicAccess::valueReads(),
		);
	}

	private static function four(string $read): string
	{
		return "$read, $read, $read, $read";
	}

}
