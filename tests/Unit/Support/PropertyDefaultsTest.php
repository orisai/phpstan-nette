<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\PropertyDefaults;
use OriPhpstan\Nette\Support\ReflectedClasses;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\VerbosityLevel;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults\Defaults;
use Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults\DefaultsPhp81;
use Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults\Kind;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function class_exists;
use function sort;
use const PHP_VERSION_ID;

/**
 * The defaults read off the declaration are the ones PHP gives the loaded class.
 */
final class PropertyDefaultsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** What PHPStan leaves open: the constant of another platform, the branch a ternary takes. */
	private const WIDER = ['global' => '2147483647|9223372036854775807', 'chosen' => 'bool'];

	public function testEveryDefaultIsTheLoadedOne(): void
	{
		$this->assertDefaults(Defaults::class);
	}

	public function testADefaultNamingAnEnumCaseDoesNotLoadTheEnum(): void
	{
		if (PHP_VERSION_ID < 80_100) {
			self::markTestSkipped('Enums are PHP 8.1.');
		}

		$types = $this->types(DefaultsPhp81::class);
		self::assertFalse(class_exists(Kind::class, false));
		self::assertSame(Kind::class . '::Small', $types['case']);
		$this->assertDefaults(DefaultsPhp81::class);
	}

	/**
	 * @param class-string $class
	 */
	private function assertDefaults(string $class): void
	{
		$expected = [];
		foreach ((new ReflectionClass($class))->getDefaultProperties() as $name => $value) {
			$expected[$name] = ConstantTypeHelper::getTypeFromValue($value)->describe(VerbosityLevel::precise());
		}

		$types = $this->types($class);
		$names = array_keys($expected);
		$read = array_keys($types);
		sort($names);
		sort($read);
		self::assertSame($names, $read);
		foreach ($expected as $name => $type) {
			self::assertSame(self::WIDER[$name] ?? $type, $types[$name], $name);
		}
	}

	/**
	 * @return array<string, string>
	 */
	private function types(string $class): array
	{
		$defaults = new PropertyDefaults(self::getContainer()->getByType(InitializerExprTypeResolver::class));
		$reflection = ReflectedClasses::find($class);
		self::assertNotNull($reflection);

		$types = [];
		foreach ($reflection->getNativeReflection()->getProperties() as $property) {
			if (PropertyDefaults::has($property)) {
				$types[$property->getName()] = $defaults->typeOf($property)->describe(VerbosityLevel::precise());
			}
		}

		return $types;
	}

}
