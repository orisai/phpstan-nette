<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Composer\InstalledVersions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function file_get_contents;
use function implode;
use function sort;
use function unserialize;
use function version_compare;

// What files outside the render paths do to a template class (TemplatePropertyJudge): test code and files only reading
// its properties are no reason to leave it to PHPStan, a write elsewhere makes a finding possible only when it may
// write onto an object of the class, a control's $presenter is assigned where every creation of the control is a
// component factory of an attached parent and not assigned at a render of a `new` one no path attached, and a value the template factory assigns against the property's type is
// skipped since nette/application 3.2.7 and a TypeError before.
final class TemplatePropertiesOutsideSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	public function testOutsideFilesAndTheTemplateFactory(): void
	{
		$scenario = self::scenario('template-properties-outside');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$expected = [
				'EarlyRenderControl.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template'
					. ' property EarlyRenderTemplate::$presenter might not be assigned: render path EarlyRenderControl::render()'
					. ' does not always assign it.',
				'EarlyRunner.php:13 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' EarlyRenderTemplate::$presenter is not assigned in this render of EarlyRenderControl: the object rendered here is not attached to'
					. ' a presenter.',
				'HeadlineControl.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' HeadlineTemplate::$headline is not assigned on any render path of HeadlineControl.',
				'HintedControl.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
					. ' HintedTemplate::$hinted might not be assigned: render path HintedControl::render() does not always'
					. ' assign it.',
				'LegacyRunner.php:13 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' StandaloneTemplate::$presenter is not assigned in this render of StandaloneControl: the object rendered here is not attached to'
					. ' a presenter.',
				'LooseRenderTemplate.php:10 :: property.uninitialized :: Class LooseRenderTemplate has an uninitialized'
					. ' property $presenter. Give it default value or assign it in the constructor.',
				'ReassignedControl.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template'
					. ' property ReassignedTemplate::$presenter might not be assigned: render path ReassignedControl::render()'
					. ' does not always assign it.',
				'Reassigner.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' ReassignedTemplate::$presenter is not assigned in this render of ReassignedControl: the object rendered here is not attached to'
					. ' a presenter.',
				'ShopPresenter.php:10 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' ShopDetailTemplate::$item is not assigned on any render path of ShopPresenter.',
				'StandaloneControl.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
					. ' StandaloneTemplate::$presenter might not be assigned: render path StandaloneControl::render() does'
					. ' not always assign it.',
			];
			if (version_compare((string) InstalledVersions::getVersion('nette/application'), '3.2.7', '<')) {
				$expected[] = 'MismatchControl.php:16 :: orisai.nette.latte.templatePropertyFactoryTypeError :: Template'
					. ' property MismatchTemplate::$control does not accept what the template factory assigns: creating the'
					. ' template of MismatchControl throws a TypeError.';
				sort($expected);
			}

			$run = $scenario->settle();
			self::assertSame(implode("\n", $expected), $run->getErrorText());
			$tips = [];
			foreach (self::storedFindings($scenario) as $renderer => $findings) {
				foreach ($findings as $finding) {
					$tips[] = $renderer . '::$' . $finding['property'] . ' ' . (string) $finding['tip'];
				}
			}

			self::assertSame(self::expectedTips(), $tips);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function expectedTips(): array
	{
		$tips = [
			'EarlyRenderControl::$presenter EarlyRunner.php:13 renders EarlyRenderControl outside a presenter, where the'
				. ' template factory assigns no $presenter.',
			'EarlyRunner::$presenter EarlyRunner.php:13 renders a new EarlyRenderControl no path attaches before the render, and the template'
				. ' factory assigns $presenter only to a control attached to a presenter.',
			'HeadlineControl::$headline ',
			'HintedControl::$hinted Hinter.php:12, outside the render paths, may write $hinted on a template.',
			'LegacyRunner::$presenter LegacyRunner.php:13 renders a new StandaloneControl no path attaches before the render, and the template'
				. ' factory assigns $presenter only to a control attached to a presenter.',
		];
		if (version_compare((string) InstalledVersions::getVersion('nette/application'), '3.2.7', '<')) {
			$tips[] = 'MismatchControl::$control The template factory assigns MismatchControl to MismatchTemplate::$control'
				. ' of type OtherControl.';
		}

		$tips[] = 'ReassignedControl::$presenter Reassigner.php:15 renders ReassignedControl outside a presenter, where'
			. ' the template factory assigns no $presenter.';
		$tips[] = 'Reassigner::$presenter Reassigner.php:15 renders a new ReassignedControl no path attaches before the'
			. ' render, and the template factory assigns $presenter only to a control attached to a presenter.';
		$tips[] = 'ShopPresenter::$item ';
		$tips[] = 'StandaloneControl::$presenter LegacyRunner.php:13 renders StandaloneControl outside a presenter, where'
			. ' the template factory assigns no $presenter.';

		return $tips;
	}

	/**
	 * @return array<string, list<array{property: string, tip: string|null}>>
	 */
	private static function storedFindings(InvalidationScenario $scenario): array
	{
		$stored = unserialize(
			(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
			['allowed_classes' => false],
		);
		self::assertIsArray($stored);

		/** @var array<string, list<array{property: string, tip: string|null}>> $findings */
		$findings = $stored['answers']['findings'];

		return $findings;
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
					'projectType' => 'closed',
					'orisai.trace.testPaths' => [$paths[0] . '/tests'],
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
				'GenericBaseControl' => <<<'PHP'
/**
 * @template T of Nette\Application\UI\Template
 * @property-read T $template
 */
abstract class GenericBaseControl extends Control
{

	/**
	 * @return class-string<T>
	 */
	abstract protected function getTemplateClass(): string;

	/**
	 * @return class-string<T>
	 */
	final public function formatTemplateClass(): string
	{
		return $this->getTemplateClass();
	}

}
PHP,
				'UiBaseTemplate' => <<<'PHP'
/**
 * @template C of Control
 */
abstract class UiBaseTemplate extends Template
{

	/** @var C */
	public Control $control;

	/** @var array<object> */
	public array $flashes = [];

	final public function __construct(Latte\Engine $latte)
	{
		parent::__construct($latte);
	}

}
PHP,
				'ChatControl' => <<<'PHP'
/**
 * @extends GenericBaseControl<ChatTemplate>
 */
final class ChatControl extends GenericBaseControl
{

	public bool $grid = false;

	public function __construct()
	{
		$this->onAnchor[] = function (): void {
			$this->grid = true;
		};
	}

	/**
	 * @param array<mixed> $params
	 */
	public function loadState(array $params): void
	{
		parent::loadState($params);
		if ($this->grid) {
			return;
		}

		$this->grid = true;
	}

	protected function getTemplateClass(): string
	{
		return ChatTemplate::class;
	}

	public function render(): void
	{
		if ($this->grid) {
			$this->template->conversations = ['a'];
		}

		$this->template->pill = 'p';
		$this->template->active = null;
		$this->template->me = 1;
		$this->template->setFile(__DIR__ . '/chat.latte');
		$this->template->render();
	}

	public function renderFragment(): string
	{
		return $this->template->getLatte()->renderToString(__DIR__ . '/fragment.latte', ['me' => 1]);
	}

}
PHP,
				'ChatTemplate' => <<<'PHP'
/**
 * @extends UiBaseTemplate<ChatControl>
 */
final class ChatTemplate extends UiBaseTemplate
{

	/** @var list<string> */
	public array $conversations = [];

	public string $pill;

	public ?string $active;

	public int $me;

}
PHP,
				'HostPresenter' => <<<'PHP'
/**
 * @property-read HostTemplate $template
 */
final class HostPresenter extends Presenter
{

	private AttachedControlFactory $attachedFactory;

	public function __construct(AttachedControlFactory $attachedFactory)
	{
		parent::__construct();
		$this->attachedFactory = $attachedFactory;
	}

	protected function createComponentChat(): ChatControl
	{
		return new ChatControl();
	}

	protected function createComponentAttached(): AttachedControl
	{
		return $this->attachedFactory->create();
	}

	protected function createComponentStandalone(): StandaloneControl
	{
		return new StandaloneControl();
	}

}
PHP,
				'HostTemplate' => <<<'PHP'
final class HostTemplate extends Template
{

}
PHP,
				'AttachedControlFactory' => <<<'PHP'
interface AttachedControlFactory
{

	public function create(): AttachedControl;

}
PHP,
				'AttachedControl' => <<<'PHP'
/**
 * @property-read AttachedTemplate $template
 */
final class AttachedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/attached.latte');
	}

	protected function createComponentNested(): NestedControl
	{
		return new NestedControl();
	}

}
PHP,
				'AttachedTemplate' => <<<'PHP'
final class AttachedTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'NestedControl' => <<<'PHP'
/**
 * @property-read NestedTemplate $template
 */
final class NestedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/nested.latte');
	}

}
PHP,
				'NestedTemplate' => <<<'PHP'
final class NestedTemplate extends Template
{

	public HostPresenter $presenter;

}
PHP,
				'StandaloneControl' => <<<'PHP'
/**
 * @property-read StandaloneTemplate $template
 */
final class StandaloneControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/standalone.latte');
	}

}
PHP,
				'StandaloneTemplate' => <<<'PHP'
final class StandaloneTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'LegacyRunner' => <<<'PHP'
final class LegacyRunner
{

	public function run(): void
	{
		$control = new StandaloneControl();
		$control->render();
	}

}
PHP,
				'MountedControl' => <<<'PHP'
/**
 * @property-read MountedTemplate $template
 */
final class MountedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/mounted.latte');
	}

}
PHP,
				'MountedTemplate' => <<<'PHP'
final class MountedTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'Mounter' => <<<'PHP'
final class Mounter
{

	public function mount(HostPresenter $presenter): void
	{
		$control = new MountedControl();
		$presenter->addComponent($control, 'mounted');
		$control->render();
	}

}
PHP,
				'EarlyRenderControl' => <<<'PHP'
/**
 * @property-read EarlyRenderTemplate $template
 */
final class EarlyRenderControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/early-render.latte');
	}

}
PHP,
				'EarlyRenderTemplate' => <<<'PHP'
final class EarlyRenderTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'EarlyRunner' => <<<'PHP'
final class EarlyRunner
{

	public function run(HostPresenter $presenter): void
	{
		$control = new EarlyRenderControl();
		$control->render();
		$presenter->addComponent($control, 'early');
	}

}
PHP,
				'LooseRenderControl' => <<<'PHP'
/**
 * @property-read LooseRenderTemplate $template
 */
final class LooseRenderControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/loose-render.latte');
	}

}
PHP,
				'LooseRenderTemplate' => <<<'PHP'
final class LooseRenderTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'HeadlineControl' => <<<'PHP'
/**
 * @property-read HeadlineTemplate $template
 */
final class HeadlineControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/headline.latte');
	}

}
PHP,
				'HeadlineTemplate' => <<<'PHP'
final class HeadlineTemplate extends Template
{

	public string $headline;

}
PHP,
				'Writer' => <<<'PHP'
final class Writer
{

	private stdClass $template;

	public function __construct()
	{
		$this->template = new stdClass();
	}

	public function fill(HeadlineControl $control): string
	{
		$this->template->headline = 'h';

		return $control->getTemplate()->headline;
	}

}
PHP,
				'HintedControl' => <<<'PHP'
/**
 * @property-read HintedTemplate $template
 */
final class HintedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/hinted.latte');
	}

}
PHP,
				'HintedTemplate' => <<<'PHP'
final class HintedTemplate extends Template
{

	public int $hinted;

}
PHP,
				'Hinter' => <<<'PHP'
final class Hinter
{

	public function hint(HintedControl $control): void
	{
		$control->getTemplate()->hinted = 1;
	}

}
PHP,
				'OtherControl' => <<<'PHP'
final class OtherControl extends Control
{

}
PHP,
				'MismatchControl' => <<<'PHP'
/**
 * @property-read MismatchTemplate $template
 */
final class MismatchControl extends Control
{

	public function render(): void
	{
		$this->template->control = new OtherControl();
		$this->template->render(__DIR__ . '/mismatch.latte');
	}

}
PHP,
				'ReassignedControl' => <<<'PHP'
/**
 * @property-read ReassignedTemplate $template
 */
final class ReassignedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/reassigned.latte');
	}

}
PHP,
				'ReassignedTemplate' => <<<'PHP'
final class ReassignedTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'ReattachedControl' => <<<'PHP'
/**
 * @property-read ReattachedTemplate $template
 */
final class ReattachedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/reattached.latte');
	}

}
PHP,
				'ReattachedTemplate' => <<<'PHP'
final class ReattachedTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'Reassigner' => <<<'PHP'
final class Reassigner
{

	public function swap(HostPresenter $presenter): void
	{
		$control = new ReassignedControl();
		$presenter->addComponent($control, 'swapped');
		$control = new ReassignedControl();
		$control->render();
	}

	public function reattach(HostPresenter $presenter): void
	{
		$control = new ReattachedControl();
		$presenter->addComponent($control, 'first');
		$control = new ReattachedControl();
		$presenter->addComponent($control, 'second');
		$control->render();
	}

}
PHP,
				'UserEntity' => <<<'PHP'
final class UserEntity
{

}
PHP,
				'AccountPresenter' => <<<'PHP'
/**
 * @property-read AccountTemplate $template
 */
final class AccountPresenter extends Presenter
{

	public function actionDefault(): void
	{
	}

	protected function beforeRender(): void
	{
		$this->template->user = new UserEntity();
	}

}
PHP,
				'AccountTemplate' => <<<'PHP'
final class AccountTemplate extends Template
{

	public UserEntity $user;

}
PHP,
				'ShopPresenter' => <<<'PHP'
final class ShopPresenter extends Presenter
{

	public function actionDetail(): void
	{
	}

}
PHP,
				'ShopDetailTemplate' => <<<'PHP'
final class ShopDetailTemplate extends Template
{

	public string $item;

}
PHP,
				'MismatchTemplate' => <<<'PHP'
final class MismatchTemplate extends Template
{

	public OtherControl $control;

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = self::php($body);
		}

		$corpus['tests/ChatControlTest.php'] = self::php(<<<'PHP'
final class ChatControlTest
{

	public function testRender(): void
	{
		$template = $this->render(new ChatControl());
		$conversations = $this->conversations($template);
		$conversations[] = 'x';
		$standalone = new StandaloneControl();
		$standalone->render();
	}

	private function render(ChatControl $control): ChatTemplate
	{
		$control->render();

		return $control->template;
	}

	/**
	 * @return list<string>
	 */
	private function conversations(ChatTemplate $template): array
	{
		return $template->conversations;
	}

}
PHP);

		$corpus['templates/Account/default.latte'] = "ok\n";
		$corpus['templates/Shop/detail.latte'] = "ok\n";
		foreach (['chat', 'fragment', 'attached', 'nested', 'standalone', 'loose-render', 'mounted', 'early-render', 'headline', 'hinted', 'mismatch', 'reassigned', 'reattached'] as $template) {
			$corpus[$template . '.latte'] = "ok\n";
		}

		return $corpus;
	}

	private static function php(string $body): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Presenter;\n"
			. "use Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
	}

}
