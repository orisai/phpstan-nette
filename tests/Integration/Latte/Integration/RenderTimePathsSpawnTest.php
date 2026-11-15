<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

// Every registration of a renderer reaches every template it renders, whichever path renders it.
final class RenderTimePathsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('render-time-paths');
		$this->project->write('mapping-loader.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'scratch' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['*' => '*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testRegistrationInOneActionAndAViewChangeInAnother(): void
	{
		$this->project->write('src/OrderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class OrderPresenter extends Nette\Application\UI\Presenter
{

	public function actionA(): void
	{
		$this->template->addFilter('foo', 'strtoupper');
	}

	public function actionB(): void
	{
	}

	public function actionC(): void
	{
		$this->setView('a');
	}

}

PHP);
		$this->project->write('src/templates/Order/a.latte', "{='x'|foo}\n{='x'|nope}\n");
		$this->project->write('src/templates/Order/b.latte', "{='x'|foo}\n");

		self::assertSame(
			["templates/Order/a.latte:2 orisai.nette.latte.unknownFilter Unknown Latte filter 'nope'."],
			$this->analyse(),
		);
	}

	public function testRegistrationAfterAnExplicitRender(): void
	{
		$this->project->write('src/WidgetControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class WidgetControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/widget.latte');
		$this->template->addFilter('late', 'strtoupper');
	}

}

PHP);
		$this->project->write('src/widget.latte', "{='x'|late}\n{='x'|nope}\n");

		self::assertSame(
			["widget.latte:2 orisai.nette.latte.unknownFilter Unknown Latte filter 'nope'."],
			$this->analyse(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
							'firstPartyPaths' => [$this->project->path('src')],
							'templateFactoryContainerLoader' => $this->project->path('mapping-loader.php'),
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
