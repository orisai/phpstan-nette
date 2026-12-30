<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use DateTimeImmutable;
use DateTimeInterface;
use OriPhpstan\Nette\Link\ApplicationVersion;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\NetteLinkRuntime;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BenevolentUnionType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\Status;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_sum;
use function count;
use function explode;
use function in_array;
use function ltrim;
use function sprintf;
use function var_export;
use const PHP_INT_MAX;

/**
 * The judge never contradicts the installed nette/application: a compatible argument type has only values Nette
 * converts, an incompatible one none.
 */
final class ArgumentJudgeTest extends PHPStanTestCase
{

	use VersionGroupGate;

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

		yield 'numeric string' => [
			new IntersectionType([new StringType(), new AccessoryNumericStringType()]),
			['5', '-5', '1.5', '05', '1e3', ' 5', '+5', '1.50'],
		];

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
			ApplicationVersion::convertsEnums(),
			true,
			true,
		);

		foreach (self::TYPES as $type) {
			$converted = [];
			foreach ($values as $value) {
				$converted[] = NetteLinkRuntime::converts($value, $type) ? 1 : 0;
			}

			$verdict = $judge->judge($argument, $type);
			$message = sprintf('%s into %s', $argument->describe(VerbosityLevel::precise()), $type);
			if ($verdict === ArgumentJudge::COMPATIBLE && !self::widened($argument, $type)) {
				self::assertSame(count($values), array_sum($converted), $message);
			} elseif ($verdict === ArgumentJudge::INCOMPATIBLE) {
				self::assertSame(0, array_sum($converted), $message);
			}
		}
	}

	/**
	 * What a link argument of each declared parameter type takes, the same on every supported nette/application line.
	 *
	 * @return iterable<string, array{string, list<mixed>, list<mixed>}>
	 */
	public static function provideAcceptedValues(): iterable
	{
		yield 'int' => ['int', [5, 5.0, -5, 0, 1, true, false, '5', '-5', '0', '1'], [
			1.5, '05', '1.5', '1e3', ' 5', '5 ', '+5', '', 'true', 'abc', '1.0', [1],
		]];

		yield 'float' => ['float', [5, 1.5, true, '1', '5', '1.5', '-5', '1.0'], ['1.50', '05', '1e3', ' 5', '', 'abc', [1]]];
		yield 'bool' => ['bool', [true, false, 0, 1, '0', '1'], [5, 5.0, -5, '', 'true', 'false', '5', 'abc', [1]]];
		yield 'string' => ['string', [5, 1.5, 5.0, true, false, '', '05', 'abc'], [[1]]];
		yield 'array' => ['array', [[1], []], [5, '5', '', true]];
		yield 'untyped' => ['scalar', [5, 1.5, true, '', 'abc', null], [[1]]];
	}

	/**
	 * @param list<mixed> $accepted
	 * @param list<mixed> $refused
	 *
	 * @dataProvider provideAcceptedValues
	 */
	public function testTheAcceptedValues(string $type, array $accepted, array $refused): void
	{
		$judge = new ArgumentJudge(self::getContainer()->getByType(ReflectionProvider::class), false, true, true);
		foreach ($accepted as $value) {
			$message = sprintf('%s into %s', var_export($value, true), $type);
			self::assertTrue(NetteLinkRuntime::converts($value, $type), $message);
			if ($value !== null) {
				self::assertSame(
					ArgumentJudge::COMPATIBLE,
					$judge->judge(ConstantTypeHelper::getTypeFromValue($value), $type),
					$message,
				);
			}
		}

		foreach ($refused as $value) {
			$message = sprintf('%s into %s', var_export($value, true), $type);
			self::assertFalse(NetteLinkRuntime::converts($value, $type), $message);
			self::assertSame(
				ArgumentJudge::INCOMPATIBLE,
				$judge->judge(ConstantTypeHelper::getTypeFromValue($value), $type),
				$message,
			);
		}
	}

	public function testMixedFitsWhereTheLevelDoesNotCheckIt(): void
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$explicit = new MixedType(true);
		$implicit = new MixedType();
		$union = new UnionType([new IntegerType(), $explicit]);

		self::assertSame(
			[ArgumentJudge::COMPATIBLE, ArgumentJudge::COMPATIBLE, ArgumentJudge::COMPATIBLE],
			self::verdicts(new ArgumentJudge($reflectionProvider, false, false, false), [$explicit, $implicit, $union]),
		);
		self::assertSame(
			[ArgumentJudge::POSSIBLE, ArgumentJudge::COMPATIBLE, ArgumentJudge::POSSIBLE],
			self::verdicts(new ArgumentJudge($reflectionProvider, false, true, false), [$explicit, $implicit, $union]),
		);
		self::assertSame(
			[ArgumentJudge::POSSIBLE, ArgumentJudge::POSSIBLE, ArgumentJudge::POSSIBLE],
			self::verdicts(new ArgumentJudge($reflectionProvider, false, true, true), [$explicit, $implicit, $union]),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAScalarConvertsToAnEnumWhereTheInstalledNetteConvertsIt(): void
	{
		$converts = NetteLinkRuntime::converts('active', Status::class);
		self::assertSame($converts, ApplicationVersion::convertsEnums());

		$judge = new ArgumentJudge(
			self::getContainer()->getByType(ReflectionProvider::class),
			ApplicationVersion::convertsEnums(),
			true,
			true,
		);
		self::assertSame(
			$converts ? ArgumentJudge::POSSIBLE : ArgumentJudge::INCOMPATIBLE,
			$judge->judge(new ConstantStringType('active'), Status::class),
		);
	}

	public function testABenevolentUnionFitsByItsBestMemberUnlessPhpstanChecksIt(): void
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$key = new BenevolentUnionType([new IntegerType(), new StringType()]);
		$judge = new ArgumentJudge($reflectionProvider, false, true, true);

		self::assertSame(ArgumentJudge::COMPATIBLE, $judge->judge($key, 'int'));
		self::assertSame(ArgumentJudge::INCOMPATIBLE, $judge->judge($key, 'array'));
		self::assertSame(
			ArgumentJudge::POSSIBLE,
			$judge->judge(new UnionType([new IntegerType(), new StringType()]), 'int'),
		);
		self::assertSame(
			ArgumentJudge::POSSIBLE,
			(new ArgumentJudge($reflectionProvider, false, true, true, true))->judge($key, 'int'),
		);
	}

	public function testTheVerdicts(): void
	{
		$judge = new ArgumentJudge(self::getContainer()->getByType(ReflectionProvider::class), false, true, true);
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

	private static function widened(Type $argument, string $type): bool
	{
		$members = explode('|', ltrim($type, '?'));
		$number = in_array('int', $members, true) || in_array('float', $members, true);

		return ($argument->isInteger()->yes() && in_array('float', $members, true))
			|| ($number && $argument->isNumericString()->yes() && $argument->getConstantStrings() === []);
	}

	/**
	 * @param list<Type> $arguments
	 * @return list<string>
	 */
	private static function verdicts(ArgumentJudge $judge, array $arguments): array
	{
		$verdicts = [];
		foreach ($arguments as $argument) {
			$verdicts[] = $judge->judge($argument, 'int');
		}

		return $verdicts;
	}

}
