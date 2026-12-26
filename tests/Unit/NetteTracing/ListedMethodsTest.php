<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\Component\Model\NamedMethods;
use OriPhpstan\Nette\NetteTracing\WrittenMethods;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\ListedMethods;
use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function basename;
use function strncasecmp;

/**
 * NamedMethods and WrittenMethods list what a filter of getMethods() lists, in its order.
 */
final class ListedMethodsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testMethodsOfAPrefixAreThoseOfAFilteredList(): void
	{
		$expected = self::filtered(
			static fn (ReflectionMethod $method): bool => strncasecmp($method->getName(), 'inject', 6) === 0,
		);

		self::assertCount(3, $expected);
		self::assertSame($expected, self::names(NamedMethods::startingWith(self::reflection(), 'inject')));
	}

	public function testDeclaredMethodsAreTheOwnAndTheTraits(): void
	{
		$expected = self::filtered(
			static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === ListedMethods::class,
		);

		self::assertCount(3, $expected);
		self::assertSame($expected, self::names(NamedMethods::declaredBy(self::reflection())));
	}

	public function testMethodsOfAFileAreAskedAboutOncePerFile(): void
	{
		$asked = [];
		$methods = WrittenMethods::in(self::reflection(), static function (string $file) use (&$asked): bool {
			$asked[] = basename($file);

			return basename($file) !== 'ListedMethodsParent.php';
		});

		self::assertSame(
			self::filtered(
				static fn (ReflectionMethod $method): bool => basename((string) $method->getFileName())
					!== 'ListedMethodsParent.php',
			),
			self::names($methods),
		);
		self::assertCount(3, $asked);
		self::assertSame($asked, array_values(array_unique($asked)));
	}

	/**
	 * @param callable(ReflectionMethod): bool $accepts
	 * @return list<string>
	 */
	private static function filtered(callable $accepts): array
	{
		return self::names(array_values(array_filter(self::reflection()->getMethods(), $accepts)));
	}

	/**
	 * @param list<ReflectionMethod> $methods
	 * @return list<string>
	 */
	private static function names(array $methods): array
	{
		return array_map(static fn (ReflectionMethod $method): string => $method->getName(), $methods);
	}

	/**
	 * @return ReflectionClass|ReflectionEnum
	 */
	private static function reflection()
	{
		return self::createReflectionProvider()->getClass(ListedMethods::class)->getNativeReflection();
	}

}
