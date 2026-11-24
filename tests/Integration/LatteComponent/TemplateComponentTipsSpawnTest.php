<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// The tip of a template's component read names the renderers the child is missing on, how many hold it, and then what may
// add it to those lacking it.
final class TemplateComponentTipsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-component-tips');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheTipNamesTheRenderersMissingTheChild(): void
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/TipChild.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipChild extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write('src/TipBaseWidget.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class TipBaseWidget extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/TipWidgetA.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipWidgetA extends TipBaseWidget
{

	protected function createComponentExtra(): TipChild
	{
		return new TipChild();
	}

	protected function createComponentWired(): TipChild
	{
		return new TipChild();
	}

}

PHP);
		$this->project->write('src/TipWidgetB.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipWidgetB extends TipBaseWidget
{

}

PHP);
		$this->project->write('src/TipWiring.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipWiring
{

	public function wire(TipWidgetB $widget): void
	{
		$widget->addComponent(new TipChild(), 'wired');
		$widget->addComponent(new TipChild(), 'outer');
	}

}

PHP);
		$this->project->write(
			'src/widget.latte',
			"{control extra}\n{control nope}\n{control wired}\n{control outer}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
							'firstPartyPaths' => [$this->project->path('src')],
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message']
				. ' | ' . $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		self::assertSame(
			[
				"widget.latte:1 orisai.nette.component.possiblyNoSuchComponent Component 'extra' may not exist on TipBaseWidget."
					. ' | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Check'
					. " {ifset \$control['extra']} before reading it.",
				"widget.latte:2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on TipBaseWidget."
					. ' | No renderer of the template holds it, and none declares its factory. The template is rendered by'
					. ' TipWidgetA, TipWidgetB.',
				"widget.latte:3 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on"
					. ' TipBaseWidget. | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Something'
					. " else may add it there: TipWiring::wire() adds it. Check {ifset \$control['wired']} before reading it.",
				"widget.latte:4 orisai.nette.component.possiblyNoSuchComponent Component 'outer' may not exist on"
					. ' TipBaseWidget. | None of the 2 renderers of the template, TipWidgetA, TipWidgetB, declares its factory.'
					. " Something else may add it there: TipWiring::wire() adds it. Check {ifset \$control['outer']} before"
					. ' reading it.',
			],
			$findings,
		);
	}

}
