<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Contradictions;

use ArrayObject;
use Countable;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Contradictions\DeclaredTypeJudge;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\RuleLevelHelper;
use PHPStan\Testing\PHPStanTestCase;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class DeclaredTypeJudgeTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @dataProvider provideValues
	 */
	public function testTheValueIsJudged(string $declared, string $value, string $expected): void
	{
		$types = self::getContainer()->getByType(TypeStringResolver::class);
		$judge = new DeclaredTypeJudge(self::getContainer()->getByType(RuleLevelHelper::class));

		self::assertSame($expected, $judge->judge(
			$types->resolve($declared),
			ScopeValueTyper::stated($value, $types),
		));
	}

	/**
	 * @return array<string, array{string, string, string}> a value led by `?` holds a mixed nothing states
	 */
	public static function provideValues(): array
	{
		return [
			'the type' => ['string', "'x'", DeclaredTypeJudge::FITS],
			'a subclass' => [Countable::class, ArrayObject::class, DeclaredTypeJudge::FITS],
			'int for float' => ['float', 'int', DeclaredTypeJudge::FITS],
			'another type' => ['string', 'int', DeclaredTypeJudge::CONTRADICTS],
			'a wider class' => [ArrayObject::class, Countable::class, DeclaredTypeJudge::MAY_NOT_FIT],
			'one of the values' => ['string', 'string|int', DeclaredTypeJudge::MAY_NOT_FIT],
			'nullable' => ['string', 'string|null', DeclaredTypeJudge::MAY_NOT_FIT],
			'no value' => ['string', 'never', DeclaredTypeJudge::UNKNOWN],
			'unstated' => ['string', '?mixed', DeclaredTypeJudge::UNKNOWN],
			'unstated items' => ['array<string>', '?array<mixed>', DeclaredTypeJudge::UNKNOWN],
			'unstated items of another type' => [stdClass::class, '?array<mixed>', DeclaredTypeJudge::CONTRADICTS],
		];
	}

	public function testAMixedIsFoundInsideAType(): void
	{
		$types = self::getContainer()->getByType(TypeStringResolver::class);

		self::assertTrue(DeclaredTypeJudge::holdsMixed($types->resolve('array<int, mixed>')));
		self::assertFalse(DeclaredTypeJudge::holdsMixed($types->resolve('array<int, string>')));
	}

}
