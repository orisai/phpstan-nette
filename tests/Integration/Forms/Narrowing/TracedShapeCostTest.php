<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function preg_match;
use function preg_match_all;
use const PHP_BINARY;
use const PREG_SET_ORDER;

// Every form read asks the trace once per process for each read path - the forms the old engine answers closed (built
// in their factory, a conditional field, a container, read in handlers and a render method) for the names it says may
// be there (ShapePrecision::withPossiblyAdded()), the one built by a static factory, which the old engine leaves open,
// for its whole answer, and the one of a control whose constructor its abstract parent declares for its own builder's
// answer, never the parent's join of its subclasses, and the form a property holds once for its three reads. A second analysis with the stores kept, the result cache gone,
// computes no answer: it reads what it still asks from the shape store.
final class TracedShapeCostTest extends BaseTestCase
{

	private const ASKED = [
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostHolder::$form' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostOwnerOne::form' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::editSucceeded()#0' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::edit' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::made' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::owned' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::searchSucceeded()#0' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::search' => 1,
	];

	private const ASKED_AGAIN = [
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::editSucceeded()#0' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::owned' => 1,
		'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::searchSucceeded()#0' => 1,
	];

	// The reads of locals the in-file walk types as forms or the trace alone knows hold one (a form a private method
	// returns), and the bodies traced for them: each body once, and none on a
	// second analysis, which reads the bodies' answers from the shape store.
	private const LOCAL = [50, 7];

	private const LOCAL_AGAIN = [48, 0];

	public function testAStoredAnswerIsReadAndNeverComputedAgain(): void
	{
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/cost.neon');
		try {
			[$asked, $computed, $out, $local] = self::analyse($isolated);
			self::assertSame(self::ASKED, $asked, $out);
			self::assertGreaterThan(0, $computed, $out);
			self::assertSame(self::LOCAL, $local, $out);

			[$asked, $computed, $out, $local] = self::analyse($isolated);
			self::assertSame(self::ASKED_AGAIN, $asked, $out);
			self::assertSame(0, $computed, $out);
			self::assertSame(self::LOCAL_AGAIN, $local, $out);
		} finally {
			$isolated->cleanup();
		}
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
