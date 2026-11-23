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

// A read by a computed name on the installed nette/forms and nette/component-model: `$c[$name]`, `offsetGet($name)`,
// `getComponent($name)` and `getComponent($name, false)` give whichever component is held — also one another package
// added, of a type the builder never adds — and throw (null without $throw) for a name nothing holds; a value read by a
// computed name is whatever the values hold, a warning and null for a name they lack, an Error for a typed property a
// mapping left uninitialized. The analysis types such reads as the component model's IComponent and as mixed.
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
