<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use OriPhpstan\Nette\Latte\Compile\DiscoveryClassName;

// The discovery build rewrites its store inside ResultCacheManager::restore(), after PHPStan took the stat of the
// analysed files. Since PHPStan 2.3.6 a store inside %paths% is therefore saved as changed during the analysis, and the
// next run re-analyses its rewritten files and the template referencing them once more - without changing a finding.
final class DiscoveryStoreInsidePathsTest extends LatteInvalidationMatrixCase
{

	public function testARewrittenStoreCostsOneMoreRunAndChangesNoFinding(): void
	{
		$scenario = $this->newScenario('store-inside-paths');

		try {
			$this->seed($scenario);

			$cold = $scenario->run();
			$warm = $scenario->run();
			$settled = $scenario->run();

			$template = $scenario->projectRelative('shared.latte');
			$storeFile = 'discovery/' . DiscoveryClassName::forPath($template) . '.php';
			self::assertSame(
				[$storeFile, 'discovery/class-index.php', 'discovery/rendered-roots.php', 'shared.latte'],
				$warm->getAnalysedFiles(),
				$warm->getDiagnostics(),
			);
			self::assertSame([], $settled->getAnalysedFiles(), $settled->getDiagnostics());
			self::assertSame($cold->getErrorText(), $warm->getErrorText());
			self::assertSame($cold->getErrorText(), $settled->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	protected function discoveryStorePath(string $sourceDir): string
	{
		return $sourceDir . '/discovery';
	}

}
