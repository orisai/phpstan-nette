<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use OriPhpstan\Nette\Component\Tracing\TracedComponentChildren;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\Multiplier\FactoriesControl;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function assert;
use function dirname;
use function implode;
use function strrpos;
use function substr;

/**
 * The child of a multiplier by what its factory declares and returns.
 */
final class MultiplierChildrenTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const NULLABLE = ' maybe: the factory of the multiplier may return null';

	private const UNKNOWN = ' maybe: what the factory of the multiplier returns is not known';

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideRows(): iterable
	{
		$row = 'MultiplierRow';
		foreach ([
			'arrow',
			'declared',
			'returned',
			'branches',
			'chosen',
			'injected',
			'annotated',
			'method',
			'callable',
			'united',
			'replaced',
		] as $name) {
			yield $name => [$name, $row . ' happens'];
		}

		foreach ([
			'nullable',
			'found',
			'foundByMethod',
			'fallsOff',
			'someBranch',
			'twoFactories',
			'chosenOrNull',
			'replacedByNull',
		] as $name) {
			yield $name => [$name, $row . self::NULLABLE];
		}

		foreach (['empty', 'nothing', 'endsInAssignment'] as $name) {
			yield $name => [$name, 'IComponent' . self::NULLABLE];
		}

		foreach (['someLocal', 'overwritten', 'copied', 'given', 'untyped'] as $name) {
			yield $name => [$name, $row . self::UNKNOWN];
		}

		foreach (['byReference', 'generator', 'unpacked', 'namedFunction', 'undefined', 'ofLocal'] as $name) {
			yield $name => [$name, 'IComponent' . self::UNKNOWN];
		}
	}

	/**
	 * @dataProvider provideRows
	 */
	public function testTheRow(string $multiplier, string $expected): void
	{
		$summaries = self::getContainer()->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$children = new TracedComponentChildren(
			self::getContainer()->getByType(ReflectionProvider::class),
			$summaries,
			[dirname(__DIR__, 3) . '/Doubles/Component/Multiplier'],
		);
		$answer = $children->childOf(FactoriesControl::class, $multiplier . '-5');
		self::assertNotNull($answer);
		$classes = array_map(
			static fn (string $class): string => substr($class, (int) strrpos($class, '\\') + 1),
			$answer->getClasses(),
		);
		$presence = $answer->getPresence();
		self::assertSame(
			$expected,
			implode(',', $classes) . ' ' . $presence
				. ($presence === 'happens' ? '' : ': ' . implode('; ', $answer->getOpenReasons())),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-test.neon'];
	}

}
