<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use DateTimeImmutable;
use DateTimeInterface;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\NetteLinkRuntime;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function array_sum;
use function count;
use function sprintf;
use const PHP_INT_MAX;

/**
 * The judge never contradicts the installed nette/application: a compatible argument type has only values Nette
 * converts, an incompatible one none.
 */
final class ArgumentJudgeTest extends PHPStanTestCase
{

	private const TYPES = [
		'string', 'int', 'float', 'bool', 'array', 'iterable', 'object', 'scalar', 'mixed', 'callable',
		'?int', 'int|string', 'int|array', DateTimeInterface::class, stdClass::class,
	];

	/**
	 * @return iterable<string, array{Type, list<mixed>}>
	 */
	public static function provideArguments(): iterable
	{
		yield 'int' => [new IntegerType(), [0, 1, -7, 5, PHP_INT_MAX]];
		yield 'string' => [new StringType(), ['', '5', 'abc', '1.5', ' 5', '05', '1e1', 'true', '0']];
		yield 'float' => [new FloatType(), [0.0, 1.5, 5.0, -2.25, 1e20]];
		yield 'bool' => [new BooleanType(), [true, false]];
		yield 'array' => [new ArrayType(new MixedType(), new MixedType()), [[], [1], ['a' => 'b']]];
		yield 'object' => [new ObjectType(stdClass::class), [new stdClass()]];
		yield 'date' => [new ObjectType(DateTimeImmutable::class), [new DateTimeImmutable()]];
		yield 'int or array' => [new UnionType(
			[new IntegerType(), new ArrayType(new MixedType(), new MixedType())],
		), [1, [1]]];

		yield 'constant 5' => [new ConstantIntegerType(5), [5]];
		yield 'constant 5 as string' => [new ConstantStringType('5'), ['5']];
		yield 'constant word' => [new ConstantStringType('abc'), ['abc']];
		yield 'constant leading zero' => [new ConstantStringType('05'), ['05']];
	}

	/**
	 * @param list<mixed> $values
	 *
	 * @dataProvider provideArguments
	 */
	public function testTheVerdictAgreesWithNette(Type $argument, array $values): void
	{
		$judge = new ArgumentJudge(
			self::getContainer()->getByType(ReflectionProvider::class),
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3'),
		);

		foreach (self::TYPES as $type) {
			$converted = [];
			foreach ($values as $value) {
				$converted[] = NetteLinkRuntime::converts($value, $type) ? 1 : 0;
			}

			$verdict = $judge->judge($argument, $type);
			$message = sprintf('%s into %s', $argument->describe(VerbosityLevel::precise()), $type);
			if ($verdict === ArgumentJudge::COMPATIBLE) {
				self::assertSame(count($values), array_sum($converted), $message);
			} elseif ($verdict === ArgumentJudge::INCOMPATIBLE) {
				self::assertSame(0, array_sum($converted), $message);
			}
		}
	}

	public function testTheVerdicts(): void
	{
		$judge = new ArgumentJudge(self::getContainer()->getByType(ReflectionProvider::class), false);
		$array = new ArrayType(new MixedType(), new MixedType());

		self::assertSame(
			[
				ArgumentJudge::COMPATIBLE,
				ArgumentJudge::POSSIBLE,
				ArgumentJudge::INCOMPATIBLE,
				ArgumentJudge::INCOMPATIBLE,
				ArgumentJudge::COMPATIBLE,
				ArgumentJudge::INCOMPATIBLE,
				ArgumentJudge::INCOMPATIBLE,
				ArgumentJudge::POSSIBLE,
				ArgumentJudge::POSSIBLE,
				ArgumentJudge::COMPATIBLE,
			],
			[
				$judge->judge(new IntegerType(), 'int'),
				$judge->judge(new StringType(), 'int'),
				$judge->judge($array, 'int'),
				$judge->judge(new ObjectType(stdClass::class), 'string'),
				$judge->judge(new IntegerType(), 'string'),
				$judge->judge(new ConstantStringType('abc'), 'int'),
				$judge->judge(new IntegerType(), 'callable'),
				$judge->judge(new MixedType(), 'int'),
				$judge->judge(new ObjectType(stdClass::class), DateTimeInterface::class),
				$judge->judge(new ObjectType(DateTimeImmutable::class), DateTimeInterface::class),
			],
		);
	}

}
