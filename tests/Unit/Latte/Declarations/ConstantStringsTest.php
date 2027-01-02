<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use Generator;
use OriPhpstan\Nette\Latte\Declarations\ConstantStrings;
use OriPhpstan\Trace\Support\FileReplacement;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\ConstantPaths;
use const DATE_ATOM;
use const DIRECTORY_SEPARATOR;

final class ConstantStringsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @dataProvider provideClassConstants
	 */
	public function testClassConstant(string $constant, ?string $expected, string $class = ConstantPaths::class): void
	{
		self::assertSame($expected, $this->strings()->ofClass($class, $constant));
	}

	/**
	 * @return Generator<string, array{0: string, 1: string|null, 2?: string}>
	 */
	public static function provideClassConstants(): Generator
	{
		$directory = __DIR__ . DIRECTORY_SEPARATOR . 'Fixtures';

		yield 'a literal' => ['WORD', 'part.latte'];

		yield 'the directory of the declaration' => ['DIR', $directory];

		yield 'constants joined with literals' => ['FILE', $directory . '/part.latte'];

		yield 'a global constant' => ['SEPARATED', $directory . DIRECTORY_SEPARATOR];

		yield 'a constant the class inherits' => ['NAME', $directory . '/parent.latte'];

		yield 'a constant of the parent class' => ['INHERITED', null];

		yield 'a part known at runtime' => ['AT_RUNTIME', null];

		yield 'a constant of a missing class' => ['MISSING', null];

		yield 'a number' => ['NUMBER', null];

		yield 'a constant reading itself' => ['LOOP', null];

		yield 'a missing constant' => ['GONE', null];

		yield 'a missing class' => ['NAME', null, 'Gone'];
	}

	public function testGlobalConstant(): void
	{
		self::assertSame(DATE_ATOM, $this->strings()->ofGlobal('DATE_ATOM'));
		self::assertNull($this->strings()->ofGlobal('PHP_VERSION'));
		self::assertNull($this->strings()->ofGlobal('GONE'));
	}

	private function strings(): ConstantStrings
	{
		return new ConstantStrings(
			self::getContainer()->getByType(ReflectionProvider::class),
			self::getContainer()->getByType(ScopeFactory::class),
			new FileReplacement(),
		);
	}

}
