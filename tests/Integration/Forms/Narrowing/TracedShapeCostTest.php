<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function preg_match_all;
use const PHP_BINARY;
use const PREG_SET_ORDER;

// Every form read asks the trace once per process for each read path - the forms the old engine answers closed (built
// in their factory, a conditional field, a container, read in handlers and a render method) for the names it says may
// be there (ShapePrecision::withPossiblyAdded()), the one built by a static factory, which the old engine leaves open,
// for its whole answer.
final class TracedShapeCostTest extends BaseTestCase
{

	public function testEveryFormReadAsksTheTraceOncePerProcess(): void
	{
		$root = dirname(__DIR__, 3);
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/cost.neon');
		try {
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
		} finally {
			$isolated->cleanup();
		}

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

		self::assertSame(
			[
				'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::editSucceeded()#0' => 1,
				'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::edit' => 1,
				'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::made' => 1,
				'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::searchSucceeded()#0' => 1,
				'Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost\CostPresenter::search' => 1,
			],
			$asked,
			$out,
		);
	}

}
