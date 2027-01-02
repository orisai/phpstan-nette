<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use ArrayObject;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ConstantValues;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\ConstantValues\ConstantHolder;
use Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\ConstantValues\Kind;
use function class_exists;

final class ConstantValuesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @param mixed $value
	 *
	 * @dataProvider constants
	 */
	public function testValueOfAConstantLoadsNoEnum(string $name, $value): void
	{
		$reflectionProvider = self::createReflectionProvider();

		self::assertSame(
			$value,
			(new ConstantValues($reflectionProvider))->of($reflectionProvider->getClass(ConstantHolder::class), $name),
		);
		self::assertFalse(class_exists(Kind::class, false));
		self::assertFalse(class_exists(ConstantHolder::class, false));
	}

	/**
	 * @return array<string, array{string, mixed}>
	 */
	public function constants(): array
	{
		return [
			'an expression' => ['NAME', 'name'],
			'constants of others' => ['LIST', ['name' => 'text', 'inherited' => ArrayObject::ARRAY_AS_PROPS]],
			'an enum case' => ['KIND', null],
			'a case in an array' => ['NESTED', null],
			'a case behind a constant' => ['INDIRECT', null],
			'a class that does not exist' => ['MISSING', null],
			'a constant that does not exist' => ['MISSING_CONSTANT', null],
			'no constant' => ['NOWHERE', null],
		];
	}

}
