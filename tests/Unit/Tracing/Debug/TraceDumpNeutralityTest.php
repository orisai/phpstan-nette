<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Debug;

use OriPhpstan\Nette\Tracing\Debug\TraceDump;
use PhpParser\Node;
use PHPStan\Collectors\Collector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function sprintf;
use function str_replace;

// A dumpTrace() call is a debugging aid: analysing a file with dumps gives every other rule the findings it gives the
// same file without them, and only a dump call records a trace.

/**
 * @extends RuleTestCase<EveryRuleButTheDump>
 */
final class TraceDumpNeutralityTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/../../../Fixtures/Tracing/Debug/Neutral';

	protected function getRule(): Rule
	{
		return new EveryRuleButTheDump(self::getContainer()->getServicesByTag('phpstan.rules.rule'));
	}

	/**
	 * @return list<Collector<Node, mixed>>
	 */
	protected function getCollectors(): array
	{
		$collectors = [];
		foreach (self::getContainer()->getServicesByTag('phpstan.collector') as $collector) {
			if ($collector instanceof Collector) {
				$collectors[] = $collector;
			}
		}

		return $collectors;
	}

	public function testDumpsChangeNoOtherFindingAndOnlyDumpsRecord(): void
	{
		$dump = self::getContainer()->getService('orisai.nette.tracing.traceDump');
		self::assertInstanceOf(TraceDump::class, $dump);
		$recordings = $dump->getRecordings();
		$calls = $dump->getRecorderCalls();

		$without = $this->findings('SignupWithoutDumps');
		self::assertSame($recordings, $dump->getRecordings());
		self::assertSame($calls, $dump->getRecorderCalls());
		self::assertNotSame([], $without);

		self::assertSame(
			$without,
			str_replace('SignupWithDumps', 'SignupWithoutDumps', $this->findings('SignupWithDumps')),
		);
	}

	/**
	 * @return list<string>
	 */
	private function findings(string $class): array
	{
		$findings = [];
		foreach ($this->gatherAnalyserErrors([self::FIXTURES . '/' . $class . '.php']) as $error) {
			// The test container's reflection does not see the scanned files declaring the extension's functions.
			if ($error->getIdentifier() === 'function.notFound') {
				continue;
			}

			$findings[] = sprintf(
				'%d %s %s',
				$error->getLine() ?? 0,
				$error->getIdentifier() ?? '',
				$error->getMessage(),
			);
		}

		return $findings;
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Tracing/Debug/phpstan.neon'];
	}

}
