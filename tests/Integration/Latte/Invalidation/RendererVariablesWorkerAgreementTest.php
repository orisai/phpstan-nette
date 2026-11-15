<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;
use function implode;

// Template variables PHP code assigns are read off render facts the coordinator values before the bootstrap files run
// and every spawned worker computes afresh while it analyses a template - types included, computed without a scope: a
// single process and spawned workers must find the same, and a warm run with workers must re-analyse nothing.
final class RendererVariablesWorkerAgreementTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/../Integration/Fixtures/integration.neon';

	private const EXPECTED = [
		'card.latte:1 :: property.nonObject :: Cannot access property $length on string.',
		'card.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $badge might not be defined -'
			. ' ScratchCardControl::render() assigns it only conditionally in ScratchCardControl::render().',
		'card.latte:3 :: variable.undefined :: Undefined variable: $footer - ScratchCardControl::render() assigns it only'
			. ' after rendering the template.',
		'line.latte:1 :: property.nonObject :: Cannot access property $length on string.',
		'line.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $badge might not be defined -'
			. ' ScratchCardControl::render() assigns it only conditionally in ScratchCardControl::render().',
		'open.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $anything might not be defined - its'
			. ' renderer ScratchOpenControl passes template variables in an array it does not spell out in'
			. ' ScratchOpenControl::render(), so the variables of this template are not known completely.',
	];

	public function testSingleProcessAndSpawnedWorkersAgree(): void
	{
		$single = $this->scenario('latte-renderer-variables-single', 1)->singleProcess();
		$workers = $this->scenario('latte-renderer-variables-workers', 4)->spawnWorkers();

		try {
			$this->seed($single);
			$this->seed($workers);

			$singleRun = $single->run();
			self::assertSame(implode("\n", self::EXPECTED), $singleRun->getErrorText(), $singleRun->getDiagnostics());

			$cold = $workers->run();
			self::assertFalse($cold->isCacheRestored(), $cold->getDiagnostics());
			self::assertSame($singleRun->getErrorText(), $cold->getErrorText(), $cold->getDiagnostics());

			$warm = $workers->run();
			self::assertSame(
				0,
				$warm->getReanalysedFiles(),
				'a warm run on an unchanged tree must re-analyse nothing: ' . implode(', ', $warm->getAnalysedFiles())
				. "\n" . $warm->getDiagnostics(),
			);
			self::assertSame($singleRun->getErrorText(), $warm->getErrorText());
		} finally {
			$single->cleanup();
			$workers->cleanup();
		}
	}

	private function scenario(string $name, int $processes): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				self::REAL_CONFIG_PATH,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => $paths[0] . '/discovery',
					'orisai.nette.latte.firstPartyPaths' => [$paths[0]],
					'parallel.jobSize' => 1,
					'parallel.maximumNumberOfProcesses' => $processes,
					'parallel.minimumNumberOfJobsPerProcess' => 1,
				],
			)->getConfigPath(),
		);
	}

	private function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchTitles.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchTitles
{

	public function title(): string
	{
		return '';
	}

}

PHP);
		$scenario->write('ScratchCardControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class ScratchCardControl extends Nette\Application\UI\Control
{

	public function render(bool $badged): void
	{
		$titles = new ScratchTitles();
		$this->template->title = $titles->title();
		if ($badged) {
			$this->template->badge = 1;
		}

		$this->template->render(__DIR__ . '/card.latte');
		$this->template->footer = 'x';
	}

}

PHP);
		$scenario->write('ScratchOpenControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class ScratchOpenControl extends Nette\Application\UI\Control
{

	/**
	 * @param array<string, mixed> $values
	 */
	public function render(array $values): void
	{
		$this->template->render(__DIR__ . '/open.latte', $values);
	}

}

PHP);
		$scenario->write('card.latte', "{\$title->length}\n{\$badge}\n{\$footer}\n{include 'line.latte'}\n");
		$scenario->write('line.latte', "{\$title->length}\n{\$badge}\n");
		$scenario->write('open.latte', "{\$anything}\n");

		DiscoveryStore::bootstrap(
			$scenario->getSourceDir() . '/discovery',
			[
				$scenario->projectRelative('card.latte'),
				$scenario->projectRelative('line.latte'),
				$scenario->projectRelative('open.latte'),
			],
		);
	}

}
