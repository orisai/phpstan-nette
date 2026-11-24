<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// A layout the views several presenters share extend is analysed once per view, each a context of its own, and its read
// of a child some renderers lack is reported once.
final class TemplateComponentContextsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-component-contexts');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testALayoutAnalysedInSeveralContextsReportsAReadOnce(): void
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	$file = __DIR__ . '/' . str_replace('LayoutCtx\\', '', $class) . '.php';
	if (strpos($class, 'LayoutCtx\\') === 0 && is_file($file)) {
		require_once $file;
	}
});

PHP);
		$this->project->write('src/LayoutChild.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace LayoutCtx;

final class LayoutChild extends \Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write('src/LayoutApplicationPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace LayoutCtx;

abstract class LayoutApplicationPresenter extends \Nette\Application\UI\Presenter
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

}

PHP);
		$this->project->write('src/LayoutBasePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace LayoutCtx;

abstract class LayoutBasePresenter extends LayoutApplicationPresenter
{

	protected function createComponentCrumbs(): LayoutChild
	{
		return new LayoutChild();
	}

}

PHP);
		$presenters = [
			'LayoutHome' => 'LayoutBasePresenter',
			'LayoutAdmin' => 'LayoutBasePresenter',
			'LayoutGuest' => 'LayoutApplicationPresenter',
		];
		foreach ($presenters as $name => $parent) {
			$this->project->write('src/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

namespace LayoutCtx;

final class {$name}Presenter extends $parent
{

	public function renderDefault(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/templates/list.latte');
		\$this->getTemplate()->label = 1;
	}

	public function renderDetail(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/templates/detail.latte');
		\$this->getTemplate()->label = 'detail';
	}

}

PHP);
		}

		// The views' own variables differ, so the layout extended by each is a context of its own.
		foreach (['list' => 'true', 'detail' => "'detail'"] as $view => $hideMenu) {
			$this->project->write(
				'src/templates/' . $view . '.latte',
				"{layout @layout.latte}\n{var \$hideMenu = $hideMenu}\n{block content}$view{/block}\n",
			);
		}

		$this->project->write('mapping-loader.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'layout' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['Layout' => 'LayoutCtx\\*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
		$this->project->write('src/templates/@layout.latte', <<<'LATTE'
{control crumbs}
{include content}
{control nope}
{$label}{$hideMenu}
{var $a = $presenter['crumbs']->getName()}

LATTE);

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
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message']
				. ' | ' . $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		$renderers = 'LayoutCtx\\LayoutAdminPresenter, LayoutCtx\\LayoutGuestPresenter, LayoutCtx\\LayoutHomePresenter';
		self::assertSame(
			[
				"templates/@layout.latte:1 orisai.nette.component.possiblyNoSuchComponent Component 'crumbs' may not exist on"
					. ' LayoutCtx\\LayoutApplicationPresenter. | Not every renderer of the template holds it. It is missing on'
					. " LayoutCtx\\LayoutGuestPresenter of the renderers $renderers. Check {ifset \$control['crumbs']} before"
					. ' reading it.',
				"templates/@layout.latte:3 orisai.nette.component.noSuchComponent Component 'nope' does not exist on"
					. ' LayoutCtx\\LayoutApplicationPresenter. | No renderer of the template holds it, and none declares its'
					. " factory. The template is rendered by $renderers.",
				"templates/@layout.latte:5 orisai.nette.component.possiblyNoSuchComponent Component 'crumbs' may not exist on"
					. ' LayoutCtx\\LayoutApplicationPresenter. | Not every renderer of the template holds it. It is missing on'
					. " LayoutCtx\\LayoutGuestPresenter of the renderers $renderers. Check {ifset \$presenter['crumbs']} before"
					. " reading it.\nGenerated by the {var} macro at column 1.",
			],
			$findings,
		);
	}

}
