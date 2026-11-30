<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_splice;
use function dirname;
use function file_get_contents;
use function implode;
use function str_replace;
use function strncmp;
use function unserialize;

// Which typed template properties every render of the template assigns (TemplatePropertyJudge): those are initialised,
// one a render of its renderer does not assign is reported there, and a template class the analysis cannot follow
// keeps PHPStan's own property.uninitialized.
final class TemplatePropertiesSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	private const EXPECTED = [
		'AllTemplate.php:16 :: property.uninitialized :: Class AllTemplate has an uninitialized property $user. Give it'
			. ' default value or assign it in the constructor.',
		'BarePresenter.php:13 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. " BareTemplate::\$bare might not be assigned: render path action 'edit' of BarePresenter (view 'preview') does"
			. ' not always assign it.',
		'ChildBControl.php:16 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. ' ChildBTemplate::$common might not be assigned: render path ChildBControl::render() does not always'
			. ' assign it.',
		'ChildBControl.php:26 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. ' ChildBTemplate::$common might not be assigned: render path ChildBControl::renderWide() does not always'
			. ' assign it.',
		'LooseTemplate.php:10 :: property.uninitialized :: Class LooseTemplate has an uninitialized property $loose.'
			. ' Give it default value or assign it in the constructor.',
		'MissPresenter.php:18 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. " MissTemplate::\$article might not be assigned: render path action 'edit' of MissPresenter does not always"
			. ' assign it.',
		'OutsideControl.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. ' OutsideTemplate::$hinted might not be assigned: render path OutsideControl::render() does not always assign'
			. ' it.',
		'SecondSharedControl.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' SharedTemplate::$shared is not assigned on any render path of SecondSharedControl.',
		'SubPagePresenter.php:10 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. " PageTemplate::\$page might not be assigned: render path action 'extra' of SubPagePresenter does not always"
			. ' assign it.',
		'TraitedControl.php:10 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' TraitedTemplate::$traited is not assigned on any render path of TraitedControl.',
	];

	// Where a finding has no render call of its own to stand at, its tip says why it stands where it does.
	private const CLASS_LINE_TIPS = [
		'BarePresenter' => 'It is assigned conditionally in BarePresenter::beforeRender().'
			. ' No renderPreview() or actionPreview() method of BarePresenter in its own code handles the view,'
			. ' so this is reported at actionEdit(), which the request enters by.',
		'TraitedControl' => 'TraitedControl::render() renders the template in RendersTemplate.php:12, code of no class of'
			. ' its own, so this is reported at the class.',
	];

	public function testRenderPathsDecideWhichTemplatePropertiesAreInitialised(): void
	{
		$scenario = self::scenario('template-properties');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$run = $scenario->settle();
			self::assertSame(implode("\n", self::EXPECTED), $run->getErrorText());
			$stored = unserialize(
				(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
				['allowed_classes' => false],
			);
			self::assertIsArray($stored);
			$tips = [];
			foreach (self::CLASS_LINE_TIPS as $class => $_) {
				$tips[$class] = $stored['answers']['findings'][$class][0]['tip'] ?? null;
			}

			self::assertSame(self::CLASS_LINE_TIPS, $tips);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	// The answers follow other files: a renderer no longer assigning a property reports it, and a file naming a
	// template class going away lets the class be judged, its own property.uninitialized dropped.
	public function testAnEditOfAnotherFileChangesTheAnswers(): void
	{
		$scenario = self::scenario('template-properties-edit')->spawnWorkers();
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$scenario->settle();
			$corpus = self::corpus();
			$scenario->write(
				'HelperControl.php',
				str_replace("\t\t\$this->template->filled = true;\n", '', $corpus['HelperControl.php']),
			);
			$scenario->delete('Mailer.php');
			$run = $scenario->run();
			$expected = [];
			foreach (self::EXPECTED as $line) {
				if (strncmp($line, 'LooseTemplate.php', 17) === 0) {
					continue;
				}

				$expected[] = $line;
				if (strncmp($line, 'ChildBControl.php:26', 20) === 0) {
					$expected[] = 'HelperControl.php:16 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
						. ' HelperTemplate::$filled is not assigned on any render path of HelperControl.';
				}

				if (strncmp($line, 'MissPresenter.php', 17) === 0) {
					array_splice($expected, -1, 0, [
						'LooseControl.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
						. ' LooseTemplate::$loose is not assigned on any render path of LooseControl.',
					]);
				}
			}

			self::assertSame(implode("\n", $expected), $run->getErrorText());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function scenario(string $name): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'fileExtensions' => ['php', 'latte'],
				],
			)->getConfigPath(),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		$corpus = [];
		foreach (
			[
				'AllControl' => <<<'PHP'
/**
 * @property-read AllTemplate $template
 */
final class AllControl extends Control
{

	public function render(): void
	{
		$this->template->title = 'a';
		$this->template->count = 1;
		$this->template->render(__DIR__ . '/all.latte');
	}

}
PHP,
				'AllTemplate' => <<<'PHP'
final class AllTemplate extends Template
{

	public string $title;

	public int $count;

	public AllControl $control;

	public Nette\Security\User $user;

	public string $withDefault = '';

	public ?string $nullable = null;

}
PHP,
				'MissPresenter' => <<<'PHP'
/**
 * @property-read MissTemplate $template
 */
final class MissPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->article = 'a';
	}

	public function actionEdit(): void
	{
	}

}
PHP,
				'MissTemplate' => <<<'PHP'
final class MissTemplate extends Template
{

	public string $article;

}
PHP,
				'BeforePresenter' => <<<'PHP'
/**
 * @property-read BeforeTemplate $template
 */
final class BeforePresenter extends Presenter
{

	public function actionDefault(): void
	{
	}

	public function actionEdit(): void
	{
	}

	protected function beforeRender(): void
	{
		$this->template->menu = 'm';
	}

}
PHP,
				'BeforeTemplate' => <<<'PHP'
final class BeforeTemplate extends Template
{

	public string $menu;

	public BeforePresenter $presenter;

}
PHP,
				'ParamsControl' => <<<'PHP'
/**
 * @property-read ParamsTemplate $template
 */
final class ParamsControl extends Control
{

	public function render(): void
	{
		$template = $this->template;
		$template->first = 1;
		$template->render(__DIR__ . '/params.latte', ['second' => 2]);
	}

}
PHP,
				'ParamsTemplate' => <<<'PHP'
final class ParamsTemplate extends Template
{

	public int $first;

	public int $second;

}
PHP,
				'HelperControl' => <<<'PHP'
/**
 * @property-read HelperTemplate $template
 */
final class HelperControl extends Control
{

	public function render(): void
	{
		$this->fill();
		$this->template->render(__DIR__ . '/helper.latte');
	}

	private function fill(): void
	{
		$this->template->filled = true;
	}

}
PHP,
				'HelperTemplate' => <<<'PHP'
final class HelperTemplate extends Template
{

	public bool $filled;

}
PHP,
				'BasePagePresenter' => <<<'PHP'
/**
 * @property-read PageTemplate $template
 */
abstract class BasePagePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->page = 'p';
	}

}
PHP,
				'SubPagePresenter' => <<<'PHP'
final class SubPagePresenter extends BasePagePresenter
{

	public function renderExtra(): void
	{
	}

}
PHP,
				'PageTemplate' => <<<'PHP'
final class PageTemplate extends Template
{

	public string $page;

}
PHP,
				'FirstSharedControl' => <<<'PHP'
/**
 * @property-read SharedTemplate $template
 */
final class FirstSharedControl extends Control
{

	public function render(): void
	{
		$this->template->shared = 1;
		$this->template->render(__DIR__ . '/shared.latte');
	}

}
PHP,
				'SecondSharedControl' => <<<'PHP'
/**
 * @property-read SharedTemplate $template
 */
final class SecondSharedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/shared.latte');
	}

}
PHP,
				'SharedTemplate' => <<<'PHP'
final class SharedTemplate extends Template
{

	public int $shared;

}
PHP,
				'OverrideControl' => <<<'PHP'
/**
 * @property-read OverrideTemplate $template
 */
final class OverrideControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/override.latte');
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		$template = parent::createTemplate($class);
		$template->preset = 1;

		return $template;
	}

}
PHP,
				'OverrideTemplate' => <<<'PHP'
final class OverrideTemplate extends Template
{

	public int $preset;

}
PHP,
				'BaseTpl' => <<<'PHP'
abstract class BaseTpl extends Template
{

	public string $common;

}
PHP,
				'ChildATemplate' => <<<'PHP'
final class ChildATemplate extends BaseTpl
{

}
PHP,
				'ChildBTemplate' => <<<'PHP'
final class ChildBTemplate extends BaseTpl
{

	public string $own;

}
PHP,
				'ChildAControl' => <<<'PHP'
/**
 * @property-read ChildATemplate $template
 */
final class ChildAControl extends Control
{

	public function render(): void
	{
		$this->template->common = 'c';
		$this->template->render(__DIR__ . '/child.latte');
	}

}
PHP,
				'ChildBControl' => <<<'PHP'
/**
 * @property-read ChildBTemplate $template
 */
final class ChildBControl extends Control
{

	public function render(): void
	{
		$this->template->own = 'o';
		$this->template->render(__DIR__ . '/child.latte');
	}

	public function renderWide(bool $flag): void
	{
		if ($flag) {
			$this->template->common = 'c';
		}

		$this->template->own = 'o';
		$this->template->render(__DIR__ . '/child.latte');
	}

}
PHP,
				'LooseControl' => <<<'PHP'
/**
 * @property-read LooseTemplate $template
 */
final class LooseControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/loose.latte');
	}

}
PHP,
				'LooseTemplate' => <<<'PHP'
final class LooseTemplate extends Template
{

	public string $loose;

}
PHP,
				'OutsideControl' => <<<'PHP'
/**
 * @property-read OutsideTemplate $template
 */
final class OutsideControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/outside.latte');
	}

}
PHP,
				'OutsideTemplate' => <<<'PHP'
final class OutsideTemplate extends Template
{

	public int $hinted;

}
PHP,
				'Hinter' => <<<'PHP'
final class Hinter
{

	public function hint(OutsideControl $control): void
	{
		$control->getTemplate()->hinted = 1;
	}

}
PHP,
				'MakerControl' => <<<'PHP'
final class MakerControl extends Control
{

	private Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory;

	public function __construct(Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function render(): void
	{
		$template = $this->templateFactory->createTemplate($this, FactoryTemplate::class);
		$template->made = 1;
		$template->render(__DIR__ . '/factory.latte');
	}

	public function renderPlain(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/factory.latte');
		$template->render();
	}

}
PHP,
				'FactoryTemplate' => <<<'PHP'
final class FactoryTemplate extends Template
{

	public int $made;

	public MakerControl $control;

}
PHP,
				'BarePresenter' => <<<'PHP'
/**
 * @property-read BareTemplate $template
 */
final class BarePresenter extends Presenter
{

	public function actionEdit(): void
	{
		$this->setView('preview');
	}

	protected function beforeRender(): void
	{
		if ($this->getParameter('x') !== null) {
			$this->template->bare = 'b';
		}
	}

}
PHP,
				'BareTemplate' => <<<'PHP'
final class BareTemplate extends Template
{

	public string $bare;

}
PHP,
				'RendersTemplate' => <<<'PHP'
trait RendersTemplate
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/traited.latte');
	}

}
PHP,
				'TraitedControl' => <<<'PHP'
/**
 * @property-read TraitedTemplate $template
 */
final class TraitedControl extends Control
{

	use RendersTemplate;

}
PHP,
				'TraitedTemplate' => <<<'PHP'
final class TraitedTemplate extends Template
{

	public int $traited;

}
PHP,
				'Mailer' => <<<'PHP'
final class Mailer
{

	public function send(LooseTemplate $template): string
	{
		return $template->renderToString(__DIR__ . '/loose.latte');
	}

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = "<?php declare(strict_types = 1);\n\n"
				. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Presenter;\n"
				. "use Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
		}

		foreach (
			['all', 'params', 'helper', 'shared', 'override', 'child', 'loose', 'outside', 'factory', 'traited'] as $template
		) {
			$corpus[$template . '.latte'] = "ok\n";
		}

		foreach (
			['Miss/default', 'Miss/edit', 'Before/default', 'Before/edit', 'SubPage/default', 'SubPage/extra', 'Bare/preview']
			as $view
		) {
			$corpus['templates/' . $view . '.latte'] = "ok\n";
		}

		return $corpus;
	}

}
