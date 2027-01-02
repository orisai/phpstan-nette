<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_values;
use function in_array;
use function preg_grep;
use function sort;
use function sprintf;
use function str_replace;

/**
 * Which registrations reach a template depends on the paths rendering it: on every path known, on some possibly
 * unknown, after the render unknown.
 */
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
			[
				"templates/Order/a.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter 'foo' might not exist. | It is registered when action 'a' of OrderPresenter renders this template, but not when action 'c' of OrderPresenter (view 'a') does.",
				"templates/Order/a.latte:2 orisai.nette.latte.unknownFilter Unknown Latte filter 'nope'.",
				"templates/Order/b.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter 'foo'.",
			],
			$this->analyse(),
		);
	}

	public function testRegistrationUnderACheckOfTheTemplateClass(): void
	{
		$this->project->write('src/AppTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class AppTemplate extends Nette\Bridges\ApplicationLatte\Template
{

}

PHP);
		$this->project->write('src/OrderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OrderPresenter extends Nette\Application\UI\Presenter
{

	public function actionA(): void
	{
		$template = $this->template;
		if ($template instanceof Nette\Bridges\ApplicationLatte\Template) {
			$template->addFilter('certain', 'strtoupper');
		}

		if ($template instanceof AppTemplate) {
			$template->addFilter('possible', 'strtoupper');
		}

		if ($this->template instanceof Countable) {
			$this->template->addFilter('countable', 'strtoupper');
		}

		if (!$this->template instanceof Nette\Bridges\ApplicationLatte\Template || $this->getParameter('x') === null) {
			return;
		}

		$this->template->addFilter('returned', 'strtoupper');
	}

}

PHP);
		$this->project->write(
			'src/templates/Order/a.latte',
			"{='x'|certain}\n{='x'|possible}\n{='x'|countable}\n{='x'|returned}\n",
		);

		$finding = "templates/Order/a.latte:%d orisai.nette.latte.possiblyUnknownFilter Latte filter '%s' might not exist. | Action 'a' of OrderPresenter registers it only conditionally in OrderPresenter::actionA().";
		self::assertSame(
			[
				sprintf($finding, 2, 'possible'),
				sprintf($finding, 3, 'countable'),
				sprintf($finding, 4, 'returned'),
			],
			array_values((array) preg_grep('~^templates/~', $this->analyse())),
		);
	}

	public function testRegistrationUnderACheckOfTheClassTheTemplateIsDeclaredOf(): void
	{
		$this->project->write('src/OrderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class AppTemplate extends Nette\Bridges\ApplicationLatte\Template
{

}

abstract class BasePresenter extends Nette\Application\UI\Presenter
{

	protected function beforeRender(): void
	{
		if (!$this->template instanceof AppTemplate) {
			return;
		}

		$this->template->addFilter('certain', 'strtoupper');
	}

}

/**
 * @property-read AppTemplate $template
 */
final class OrderPresenter extends BasePresenter
{

	public function actionA(): void
	{
	}

}

PHP);
		$this->project->write('src/templates/Order/a.latte', "{='x'|certain}\n");

		self::assertSame([], (array) preg_grep('~^templates/~', $this->analyse()));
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
			[
				'widget.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter \'late\'. | WidgetControl::render() registers it only after rendering the template.',
				"widget.latte:2 orisai.nette.latte.unknownFilter Unknown Latte filter 'nope'.",
			],
			$this->analyse(),
		);
	}

	public function testLifecycleGuardsTerminatorsAndHooksDecidePerPath(): void
	{
		$this->project->write('src/GuardPresenter.php', self::presenter('GuardPresenter', <<<'PHP'
	protected function beforeRender(): void
	{
		parent::beforeRender();
		if (in_array($this->getAction(), ['list'], true)) {
			$this->template->addFilter('visibleForRole', 'strtoupper');
		}

		if ($this->getView() === 'detail') {
			$this->template->addFilter('detailOnly', 'strtoupper');
		}
	}
PHP));
		$this->project->write('src/templates/Guard/list.latte', "{='x'|visibleForRole}\n");
		$this->project->write('src/templates/Guard/detail.latte', "{='x'|visibleForRole}\n{='x'|detailOnly}\n");

		$this->project->write('src/RedirectPresenter.php', self::presenter('RedirectPresenter', <<<'PHP'
	public function actionEdit(): void
	{
		if (!$this->allowed()) {
			$this->redirect('this');
		}

		try {
			$this->template->addFilter('guarded', 'strtoupper');
		} catch (\RuntimeException $e) {
			$this->error();
		}
	}

	private function allowed(): bool
	{
		return true;
	}
PHP));
		$this->project->write('src/templates/Redirect/edit.latte', "{='x'|guarded}\n");

		$this->project->write('src/StartupPresenter.php', self::presenter('StartupPresenter', <<<'PHP'
	protected function startup(): void
	{
		parent::startup();
		if ($this->getAction() === 'old') {
			$this->setView('new');
		}
	}

	public function actionOld(): void
	{
		$this->template->addFilter('legacy', 'strtoupper');
	}
PHP));
		$this->project->write('src/templates/Startup/new.latte', "{='x'|legacy}\n");

		$this->project->write('src/HelperPresenter.php', self::presenter('HelperPresenter', <<<'PHP'
	public function actionA(): void
	{
		$this->setUp();
	}

	public function renderB(): void
	{
		$this->setUp();
	}

	public function actionC(): void
	{
		$method = 'setUpOther';
		$this->$method();
	}

	private function setUp(): void
	{
		$this->countDown(2);
	}

	private function countDown(int $n): void
	{
		if ($n > 0) {
			$this->countDown($n - 1);
		}

		$this->template->addFilter('helped', 'strtoupper');
	}

	private function setUpOther(): void
	{
		$this->template->addFilter('dynamic', 'strtoupper');
	}
PHP));
		$this->project->write('src/templates/Helper/a.latte', "{='x'|helped}\n");
		$this->project->write('src/templates/Helper/b.latte', "{='x'|helped}\n");
		$this->project->write('src/templates/Helper/c.latte', "{='x'|dynamic}\n");

		$this->project->write('src/HookBasePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
abstract class HookBasePresenter extends Nette\Application\UI\Presenter
{

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->registerFilters();
	}

	abstract protected function registerFilters(): void;

}

PHP);
		$this->project->write('src/HookTrait.php', <<<'PHP'
<?php declare(strict_types = 1);

trait HookTrait
{

	protected function afterRender(): void
	{
		$this->template->addFilter('fromTrait', 'strtoupper');
	}

	public function shutdown(Nette\Application\Response $response): void
	{
		$this->template->addFilter('atShutdown', 'strtoupper');
	}

}

PHP);
		$this->project->write('src/HookPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class HookPresenter extends HookBasePresenter
{

	use HookTrait;

	public function handleRefresh(): void
	{
		$this->template->addFilter('signalled', 'strtoupper');
	}

	public function handleSave(): void
	{
		$this->template->addFilter('saved', 'strtoupper');
		$this->redirect('this');
	}

	protected function registerFilters(): void
	{
		$this->template->addFilter('hooked', 'strtoupper');
	}

}

PHP);
		$this->project->write(
			'src/templates/Hook/info.latte',
			"{='x'|hooked}\n{='x'|fromTrait}\n{='x'|atShutdown}\n{='x'|signalled}\n{='x'|saved}\n",
		);

		self::assertSame(
			[
				"templates/Guard/detail.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter 'visibleForRole'.",
				'templates/Helper/c.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter \'dynamic\' might not exist. | Action \'c\' of HelperPresenter registers it only in HelperPresenter::setUpOther(), which no lifecycle path of HelperPresenter calls.',
				'templates/Hook/info.latte:4 orisai.nette.latte.possiblyUnknownFilter Latte filter \'signalled\' might not exist. | Action \'info\' of HookPresenter registers it only in the signal handler HookPresenter::handleRefresh(), which not every request runs.',
				"templates/Hook/info.latte:5 orisai.nette.latte.unknownFilter Unknown Latte filter 'saved'.",
				"templates/Startup/new.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter 'legacy' might not exist. | It is registered when action 'old' of StartupPresenter (view 'new') renders this template, but not when action 'new' of StartupPresenter does.",
			],
			$this->analyse(),
		);
	}

	public function testSwitchRedispatchesToTheTargetAction(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/application', '>=3.2')) {
			self::markTestSkipped('Presenter::switch() needs nette/application 3.2.');
		}

		$this->project->write('src/SwitchPresenter.php', self::presenter('SwitchPresenter', <<<'PHP'
	public function actionOld(): void
	{
		$this->switch('new');
	}

	public function actionNew(): void
	{
		$this->template->addFilter('switched', 'strtoupper');
	}
PHP));
		$this->project->write('src/templates/Switch/new.latte', "{='x'|switched}\n");

		self::assertSame([], $this->analyse());
	}

	public function testRenderMethodsAndSharedTemplatesOfControls(): void
	{
		$this->project->write('src/PanelControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class PanelControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->addFilter('main', 'strtoupper');
		$this->template->render(__DIR__ . '/panel.latte');
	}

	public function renderSide(): void
	{
		$this->template->render(__DIR__ . '/side.latte');
	}

}

PHP);
		foreach (['FirstGrid' => true, 'SecondGrid' => false] as $grid => $registers) {
			$registration = $registers ? "\t\t\$this->template->addFilter('cell', 'strtoupper');\n" : '';
			$this->project->write("src/$grid.php", <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $grid extends Nette\\Application\\UI\\Control
{

	public function render(): void
	{
$registration		\$this->template->render(__DIR__ . '/grid.latte');
	}

}

PHP);
		}

		$this->project->write('src/panel.latte', "{='x'|main}\n{include 'part.latte'}\n");
		$this->project->write('src/part.latte', "{='x'|main}\n");
		$this->project->write('src/side.latte', "{='x'|main}\n");
		$this->project->write('src/grid.latte', "{='x'|cell}\n");

		self::assertSame(
			[
				'grid.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter \'cell\' might not exist. | It is registered when FirstGrid::render() renders this template, but not when SecondGrid::render() does.',
				"side.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter 'main'.",
			],
			$this->analyse(),
		);
	}

	/** A presenter whose every path redirects renders no layout, so its registrations do not reach a shared layout. */
	public function testAPresenterRenderingNoViewIsNoRendererOfTheLayout(): void
	{
		$this->project->write('src/DevPresenter.php', self::presenter('DevPresenter', <<<'PHP'
	public function actionDefault(): void
	{
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->addFilter('menu', 'strtoupper');
	}
PHP));
		$this->project->write('src/HomepagePresenter.php', self::presenter('HomepagePresenter', <<<'PHP'
	protected function startup(): void
	{
		parent::startup();
		if ($this->getAction() !== 'logout') {
			$this->redirectUrl('/content/main.php');
		}
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
	}
PHP));
		$this->project->write('src/templates/@layout.latte', "{='x'|menu}\n{include content}\n");
		$this->project->write('src/templates/Dev/default.latte', "{block content}dev{/block}\n");
		$this->project->write('src/templates/Homepage/default.latte', "{block content}home{/block}\n");

		self::assertSame([], $this->analyse());
	}

	public function testAFileAnOverriddenCreateTemplateReplacesIsNotRenderedByTheOverride(): void
	{
		$this->project->write('src/MenuBaseControl.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class MenuBaseControl extends Nette\Application\UI\Control
{

	public bool $special = false;

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		/** @var Nette\Bridges\ApplicationLatte\Template $template */
		$template = parent::createTemplate();
		if ($this->special) {
			$template->setFile(__DIR__ . '/menuSpecial.latte');
		} elseif (file_exists(__DIR__ . '/menu.latte')) {
			$template->setFile(__DIR__ . '/menu.latte');
		}

		$template->items = [];

		return $template;
	}

	public function render(): void
	{
		$this->getTemplate()->render();
	}

}

PHP);
		$this->project->write('src/PlainMenuControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainMenuControl extends MenuBaseControl
{

}

PHP);
		$this->project->write('src/OtherMenuControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherMenuControl extends MenuBaseControl
{

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		/** @var Nette\Bridges\ApplicationLatte\Template $template */
		$template = parent::createTemplate();
		$template->setFile(__DIR__ . '/otherMenu.latte');

		return $template;
	}

}

PHP);
		$this->project->write('src/menu.latte', "{\$items|length}\n");
		$this->project->write('src/menuSpecial.latte', "{\$items|length}\n");
		$this->project->write('src/otherMenu.latte', "other\n");

		self::assertSame([], $this->analyse());
	}

	/** A view no path renders is no way to a template another action renders as a string. */
	public function testAViewNoPathRendersIsNoWayToATemplateAnActionRenders(): void
	{
		$this->project->write('src/DescriptionHelper.php', <<<'PHP'
<?php declare(strict_types = 1);

trait DescriptionHelper
{

	public function formatDescription(string $description): string
	{
		return $description;
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		/** @var Nette\Bridges\ApplicationLatte\Template $template */
		$template = parent::createTemplate();
		$template->addFilter('formatDescription', [$this, 'formatDescription']);

		return $template;
	}

}

PHP);
		$this->project->write('src/HelpPresenter.php', self::presenter('HelpPresenter', <<<'PHP'
	use DescriptionHelper;

	protected function beforeRender(): void
	{
		$this->sendPayload();
	}

	public function actionReadDetail(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/templates/Help/detail.latte');
		$template->news = (string) $id;
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}
PHP));
		$this->project->write('src/templates/Help/detail.latte', "{\$news|formatDescription}\n{\$missing}\n");

		self::assertSame(
			['templates/Help/detail.latte:2 variable.undefined Undefined variable: $missing'],
			$this->analyse(),
		);
	}

	/**
	 * A file set after a redirect or a throw in a method that runs stays linked to its renderer, though no path renders
	 * it.
	 */
	public function testTemplateFilesFollowThePaths(): void
	{
		$this->project->write('src/FilePresenter.php', self::presenter('FilePresenter', <<<'PHP'
	public function actionA(): void
	{
		if ($this->getParameter('special') !== null) {
			$this->template->setFile(__DIR__ . '/files/special.latte');
			$this->template->addFilter('special', 'strtoupper');
		}

		$this->template->addFilter('common', 'strtoupper');
	}

	public function actionB(): void
	{
		$this->redirect('this');
		$this->template->setFile(__DIR__ . '/files/never.latte');
	}
PHP));
		$this->project->write('src/templates/File/a.latte', "{='x'|common}\n{='x'|special}\n");
		$this->project->write('src/files/special.latte', "{='x'|common}\n{='x'|special}\n");
		$this->project->write('src/files/never.latte', "{='x'|common}\n");

		$this->project->write('src/OutsidePresenter.php', self::presenter('OutsidePresenter', <<<'PHP'
	public function actionA(): void
	{
		$this->template->addFilter('own', 'strtoupper');
	}

	public function useAlternative(): void
	{
		$this->template->setFile(__DIR__ . '/files/alternative.latte');
	}
PHP));
		$this->project->write('src/templates/Outside/a.latte', "{='x'|own}\n");
		$this->project->write('src/files/alternative.latte', "{='x'|own}\n");

		$this->project->write('src/DeadControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class DeadControl extends Nette\Application\UI\Control
{

	public function render(bool $ready): void
	{
		$this->template->addFilter('ok', 'strtoupper');
		if ($ready) {
			$this->template->render(__DIR__ . '/live.latte');

			return;
		}

		throw new LogicException();
		$this->template->render(__DIR__ . '/dead.latte');
	}

}

PHP);
		$this->project->write('src/live.latte', "{='x'|ok}\n");
		$this->project->write('src/dead.latte', "{='x'|ok}\n");

		self::assertSame(
			[
				'dead.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter \'ok\' might not exist. | DeadControl registers it only elsewhere, as no lifecycle path of DeadControl renders this template.',
				'files/never.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter \'common\' might not exist. | FilePresenter registers it only elsewhere, as no lifecycle path of FilePresenter renders this template.',
				"templates/File/a.latte:2 orisai.nette.latte.unknownFilter Unknown Latte filter 'special'.",
			],
			$this->analyse(),
		);
	}

	/**
	 * A base control's createTemplate() override not calling the parent sets a file named after the concrete class or a
	 * shared one.
	 */
	public function testAFileACreateTemplateOverrideNamesAfterTheClass(): void
	{
		$this->project->write('src/Menu/BaseControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Menu;

/**
 * @property-read \Nette\Bridges\ApplicationLatte\Template $template
 */
abstract class BaseControl extends \Nette\Application\UI\Control
{

	public function createTemplate(?string $class = null): \Nette\Application\UI\Template
	{
		$template = parent::createTemplate();
		assert($template instanceof \Nette\Bridges\ApplicationLatte\Template);
		$template->setFile($this->templatePath());

		return $template;
	}

	protected function templatePath(): string
	{
		$reflector = new \ReflectionClass($this);

		return dirname((string) $reflector->getFileName()) . '/' . lcfirst($reflector->getShortName()) . '.latte';
	}

	public function render(): void
	{
		$this->template->render();
	}

}

PHP);
		$this->project->write('src/Menu/BasicMenuControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Menu;

abstract class BasicMenuControl extends BaseControl
{

	private \Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory;

	public function __construct(\Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function createTemplate(?string $class = null): \Nette\Application\UI\Template
	{
		$template = $this->templateFactory->createTemplate();
		$parts = explode('\\', static::class);
		$className = array_pop($parts);
		if ($className !== '') {
			$fileName = \Nette\Utils\Strings::firstLower($className);
			if (file_exists(__DIR__ . '/' . $fileName . '.latte')) {
				$template->setFile(__DIR__ . '/' . $fileName . '.latte');
			} elseif (file_exists(__DIR__ . '/default.latte')) {
				$template->setFile(__DIR__ . '/default.latte');
			}
		}

		$template->items = ['a' => 'b'];
		$template->activeItem = static fn (string $url): bool => $url !== '';

		return $template;
	}

}

PHP);
		$this->project->write('src/Menu/ProjectMenuControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Menu;

final class ProjectMenuControl extends BasicMenuControl
{

}

PHP);
		$this->project->write('src/Menu/PlainMenuControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Menu;

final class PlainMenuControl extends BasicMenuControl
{

}

PHP);
		$this->project->write(
			'src/Menu/projectMenuControl.latte',
			"{foreach \$items as \$item}{\$activeItem(\$item)}{/foreach}\n{\$missing}\n",
		);
		$this->project->write('src/Menu/default.latte', "{foreach \$items as \$item}{\$item}{/foreach}\n");

		self::assertSame(
			[
				'Menu/BasicMenuControl.php:23 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | setFile argument is not statically resolvable.',
				'Menu/PlainMenuControl.php:5 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | setFile argument is not statically resolvable.',
				'Menu/ProjectMenuControl.php:5 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | setFile argument is not statically resolvable.',
				'Menu/projectMenuControl.latte:2 variable.undefined Undefined variable: $missing',
			],
			$this->analyse([], ['Menu\\BaseControl' => 'dirname-lcfirst']),
		);
	}

	public function testATemplateObjectRendersEachFileWithWhatItsBranchAssigns(): void
	{
		$this->project->write('src/ReadPresenter.php', self::presenter('ReadPresenter', <<<'PHP'
	public bool $scenario = false;

	public function actionRead(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		if ($this->scenario) {
			$template->setFile(__DIR__ . '/files/scenario.latte');
			$template->scenario = 'scenario';
			$template->files = [$id];
		} else {
			$template->setFile(__DIR__ . '/files/project.latte');
			$template->project = 'project';
			$template->canRead = true;
		}

		$template->lang = 'cs';
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}
PHP));
		$this->project->write('src/files/scenario.latte', "{\$scenario}{\$files[0]}{\$lang}\n{\$project}\n");
		$this->project->write('src/files/project.latte', "{\$project}{\$canRead}{\$lang}\n{\$scenario}\n");

		self::assertSame(
			[
				'files/project.latte:2 variable.undefined Undefined variable: $scenario',
				'files/scenario.latte:2 variable.undefined Undefined variable: $project',
			],
			$this->analyse(),
		);
	}

	/** One setFile() call site is one finding, however many paths run it. */
	public function testAnOpaqueFileEveryActionSetsIsReportedOnce(): void
	{
		$this->project->write('src/OpaquePresenter.php', self::presenter('OpaquePresenter', <<<'PHP'
	public bool $custom = false;

	public function actionA(): void
	{
	}

	public function actionB(): void
	{
	}

	public function renderC(): void
	{
	}

	protected function afterRender(): void
	{
		parent::afterRender();
		if ($this->custom) {
			$this->template->setFile(__DIR__ . '/templates/' . $this->getName() . '/' . $this->getView() . '.latte');
		}
	}
PHP));
		$this->project->write('src/templates/Opaque/a.latte', "a\n");
		$this->project->write('src/templates/Opaque/b.latte', "b\n");
		$this->project->write('src/templates/Opaque/c.latte', "c\n");

		self::assertSame(
			[
				'OpaquePresenter.php:27 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | setFile argument is not statically resolvable.',
			],
			$this->analyse(),
		);
	}

	public function testFirstPartyEarlyTerminatingCallsAndInjectMethodsOfControls(): void
	{
		$this->project->write('src/DenyPresenter.php', self::presenter('DenyPresenter', <<<'PHP'
	public function actionEdit(): void
	{
		if ($this->getParameter('id') === null) {
			$this->deny();
		} else {
			$this->template->addFilter('allowed', 'strtoupper');
		}
	}

	protected function deny(): void
	{
		$this->flashMessage('Denied.');
	}
PHP));
		$this->project->write('src/templates/Deny/edit.latte', "{='x'|allowed}\n");

		$this->project->write('src/InjectedControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class InjectedControl extends Nette\Application\UI\Control
{

	public function injectFilters(): void
	{
		$this->template->addFilter('injected', 'strtoupper');
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/injected.latte');
	}

}

PHP);
		$this->project->write('src/injected.latte', "{='x'|injected}\n");

		self::assertSame(
			[
				'injected.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter \'injected\' might not exist. | InjectedControl::render() registers it only in InjectedControl::injectFilters(), which the container calls only when it creates InjectedControl as a service with inject enabled.',
			],
			$this->analyse(['earlyTerminatingMethodCalls' => ['DenyPresenter' => ['deny']]]),
		);
	}

	private static function presenter(string $class, string $body): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $class extends Nette\\Application\\UI\\Presenter
{

$body

}

PHP;
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @param array<string, string> $formulas
	 * @return list<string>
	 */
	private function analyse(array $parameters = [], array $formulas = []): array
	{
		$result = $this->project->analyse(
			$parameters + ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
								'formulas' => $formulas,
							],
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
			if (in_array(
				$message['identifier'],
				['method.dynamicName', 'deadCode.unreachable', 'shipmonk.deadMethod', 'orisai.nette.containerLoader.missingService'],
				true,
			)) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
