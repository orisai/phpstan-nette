<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;
use function strpos;

/** A presenter only its template may answer for ends every request with an error 404 without the template. */
final class MissingDefaultTemplateSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('missing-default-template');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAPresenterNothingAnswersFor(): void
	{
		$this->writePresenter('Gone', '');
		$this->writePresenter('Rendered', '');
		$this->project->write('src/Presenters/templates/Rendered.default.latte', "text\n");
		$this->writePresenter('OtherView', '');
		$this->project->write('src/Presenters/templates/OtherView.list.latte', "text\n");
		$this->writePresenter(
			'Startup',
			'protected function startup(): void { parent::startup(); $this->sendJson([]); }',
		);
		$this->writePresenter(
			'SetView',
			'protected function startup(): void { parent::startup(); $this->setView("x"); }',
		);
		$this->project->write('src/Presenters/templates/SetView.x.latte', "text\n");
		$this->writePresenter('Signal', 'public function handlePing(): void { $this->sendJson([]); }');
		$this->writePresenter('Base', '', 'abstract');

		self::assertSame([
			'GonePresenter.php No template file found for App\Presenters\GonePresenter::default (tried: '
				. 'src/Presenters/templates/Gone/default.latte, src/Presenters/templates/Gone.default.latte).',
		], $this->findings());
	}

	private function writePresenter(string $name, string $method, string $modifier = 'final'): void
	{
		$this->project->write('src/Presenters/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

namespace App\\Presenters;

use Nette\\Application\\UI\\Presenter;

{$modifier} class {$name}Presenter extends Presenter
{

	{$method}

}

PHP);
	}

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$this->project->write('mapping.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'scratch' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['*' => 'App\Presenters\*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true],
					'templateFactoryContainerLoader' => 'mapping.php',
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'Missing') !== false) {
				$findings[] = basename($message['file']) . ' ' . $message['message'];
			}
		}

		sort($findings);

		return $findings;
	}

}
