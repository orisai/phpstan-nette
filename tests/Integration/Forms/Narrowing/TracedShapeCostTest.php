<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function dirname;
use function preg_match;
use function preg_match_all;
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * Every form read asks the trace once per process for each read path, and a second analysis with the stores kept
 * computes no answer.
 */
final class TracedShapeCostTest extends BaseTestCase
{

	/** The read paths asking the trace: each asks once per read and the trace computes each answer once. */
	private const ASKED = [
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostHolder::$form',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostOwnerOne::form',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::editSucceeded()#0',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::edit',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::made',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::owned',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::searchSucceeded()#0',
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::search',
	];

	/**
	 * The bodies traced for the reads of locals PHPStan types as a forms container: each once, none on a second
	 * analysis.
	 */
	private const LocalBodies = 7;

	public function testAStoredAnswerIsReadAndNeverComputedAgain(): void
	{
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/cost.neon');
		try {
			[$asked, $computed, $out, $local] = self::analyse($isolated);
			self::assertSame(self::ASKED, array_keys($asked), $out);
			self::assertGreaterThan(0, $computed, $out);
			self::assertSame([self::localReads(), self::LocalBodies], $local, $out);

			[$asked, $computed, $out, $local] = self::analyse($isolated);
			self::assertSame(self::ASKED, array_keys($asked), $out);
			self::assertSame(0, $computed, $out);
			self::assertSame([self::localReads(), 0], $local, $out);
		} finally {
			$isolated->cleanup();
		}
	}

	/**
	 * Forms whose traces read each other are stored with the files of every member of the cycle: a second analysis
	 * computes nothing.
	 */
	public function testTheAnswersOfACycleAreStored(): void
	{
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/cost-cycle.neon');
		try {
			[, $computed, $out] = self::analyse($isolated);
			self::assertGreaterThan(0, $computed, $out);

			[, $computed, $out, $local] = self::analyse($isolated);
			self::assertSame(0, $computed, $out);
			self::assertSame(0, $local[1] ?? -1, $out);
		} finally {
			$isolated->cleanup();
		}
	}

	/** How often the installed PHPStan asks for the type of a local that is a forms container. */
	private static function localReads(): int
	{
		return InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=2.4.1') ? 89 : 87;
	}

	/**
	 * @return array{array<string, int>, int, string, list<int>}
	 */
	private static function analyse(IsolatedPhpstanConfig $isolated): array
	{
		$root = dirname(__DIR__, 3);
		$process = new Process(
			[
				PHP_BINARY,
				dirname($root) . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'-c',
				$isolated->getConfigPath(),
				'--error-format=raw',
				'--no-progress',
				'--debug',
			],
			dirname($root),
		);
		$process->setTimeout(600.0);
		$process->run();
		$out = $process->getOutput() . $process->getErrorOutput();

		preg_match_all(
			'~' . TracedAskCountRule::PREFIX . '\|(?<key>[^|]+)\|(?<count>\d+)~',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$asked = [];
		foreach ($matches as $match) {
			$asked[$match['key']] = (int) $match['count'];
		}

		$computed = preg_match('~' . TracedAskCountRule::COMPUTED . '\|(?<count>\d+)~', $out, $match) === 1
			? (int) $match['count']
			: -1;

		$local = preg_match('~' . TracedAskCountRule::LOCAL . '\|(?<reads>\d+)\|(?<bodies>\d+)~', $out, $match) === 1
			? [(int) $match['reads'], (int) $match['bodies']]
			: [];

		return [$asked, $computed, $out, $local];
	}

}
