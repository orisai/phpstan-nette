<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use Nette\Application\UI\Multiplier;
use OriPhpstan\Nette\Component\MultiplierRowCheckRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function range;

/**
 * @extends RuleTestCase<MultiplierRowCheckRule>
 */
final class MultiplierRowCheckRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/../../Doubles/Component/Multiplier';

	private const TIP = 'The multiplier creates a child it lacks when the child is read, by the check too. Iterate'
		. ' getComponents() to know which exist.';

	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(MultiplierRowCheckRule::class);
	}

	/** A factory proven to give a component; the others decide only where createComponent() refuses null */
	public function testTheFactories(): void
	{
		$this->analyse(
			[self::FIXTURES . '/FactoriesControl.php'],
			array_map(
				static fn (int $line): array => self::finding('5', 'in isset()', $line),
				[...range(23, 33), ...(self::refusesNull() ? range(38, 50) : [])],
			),
		);
	}

	public function testTheChecks(): void
	{
		$refusesNull = self::refusesNull();
		$this->analyse([self::FIXTURES . '/ChecksControl.php'], [
			self::finding('5', 'in isset()', 21),
			self::finding('5', 'in empty()', 22),
			self::finding('5', 'on left side of ??', 23),
			self::finding('5', 'in offsetExists()', 24),
			self::finding('name', 'in isset()', 25),
			self::finding('5', 'in isset()', 25),
			self::finding('5', 'in isset()', 26),
			self::finding('5', 'in isset()', 42),
			self::finding('5', 'in isset()', 43),
			...($refusesNull ? [self::finding('5', 'in isset()', 47)] : []),
			...($refusesNull ? [self::finding('5', 'in isset()', 58)] : []),
		]);
	}

	/** The child a local holds is judged by the factory of the one read assigned to it on every path */
	public function testTheChecksOfALocal(): void
	{
		$this->analyse(
			[self::FIXTURES . '/LocalChecksControl.php'],
			array_map(
				static fn (int $line): array => self::finding('5', 'in isset()', $line),
				[16, 18, 20, 22, ...(self::refusesNull() ? [28, 33, 37, 39, 42, 56] : [])],
			),
		);
	}

	/**
	 * @return array{string, int, string}
	 */
	private static function finding(string $name, string $spelling, int $line): array
	{
		return ["Component '$name' $spelling always exists on " . Multiplier::class . '.', $line, self::TIP];
	}

	private static function refusesNull(): bool
	{
		$type = (new ReflectionMethod(Multiplier::class, 'createComponent'))->getReturnType();

		return $type !== null && !$type->allowsNull();
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../../extension.neon'];
	}

}
