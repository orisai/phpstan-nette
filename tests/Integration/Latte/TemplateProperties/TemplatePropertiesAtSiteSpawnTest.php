<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function file_get_contents;
use function implode;
use function unserialize;

// Templates created at a call site (TemplateFactory::createTemplate() with a constant class, `new X($latte)`): the
// template class is a contract the creating code fulfils, so a property no assignment on the way from the creation to a
// render of that object fills, nor the template factory for that creation, is reported at the render call.
final class TemplatePropertiesAtSiteSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	private const CONTAINER_LOADER = __DIR__ . '/../../../Unit/Latte/Includes/Fixtures/user-wired-container-loader.php';

	private const EXPECTED = [
		'DynamicControl.php:27 :: orisai.nette.latte.templatePropertiesNotFollowed :: Template properties of the template'
			. ' DynamicControl::render() creates here are not checked: its class is not a constant.',
		'DynamicTemplate.php:11 :: property.uninitialized :: Class DynamicTemplate has an uninitialized property'
			. ' $dynamic. Give it default value or assign it in the constructor.',
		'EscapeControl.php:21 :: orisai.nette.latte.templatePropertiesNotFollowed :: Template properties of a template'
			. ' EscapeControl::render() hands on are not checked: the analysis does not follow it where it is stored or'
			. ' passed.',
		'EscapeTemplate.php:11 :: property.uninitialized :: Class EscapeTemplate has an uninitialized property'
			. ' $escaped. Give it default value or assign it in the constructor.',
		'HandedTemplate.php:11 :: property.uninitialized :: Class HandedTemplate has an uninitialized property'
			. ' $handed. Give it default value or assign it in the constructor.',
		'LooseSiteControl.php:21 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. ' LooseSiteTemplate::$presenter might not be assigned: render path LooseSiteControl::render() does not'
			. ' always assign it.',
		'MailPresenter.php:23 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' MailTemplate::$body is not assigned on any render path of MailPresenter.',
		'MailPresenter.php:8 :: orisai.nette.latte.fileDiscoveryOpaque :: Template file discovery is opaque. |'
			. ' presenter name unresolved: no mapping reverse-maps class MailPresenter.',
		'MissingControl.php:22 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' MissingTemplate::$title is not assigned on any render path of MissingControl.',
		'NewControl.php:22 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' NewTemplate::$presenter is not assigned on any render path of NewControl.',
		'NoneControl.php:21 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
			. ' NoneTemplate::$control is not assigned on any render path of NoneControl.',
		'StoredControl.php:20 :: orisai.nette.latte.templatePropertiesNotFollowed :: Template properties of a template'
			. ' StoredControl::prepare() hands on are not checked: the analysis does not follow it where it is stored or'
			. ' passed.',
		'StoredTemplate.php:11 :: property.uninitialized :: Class StoredTemplate has an uninitialized property'
			. ' $kept. Give it default value or assign it in the constructor.',
		'StoredTemplate.php:13 :: property.uninitialized :: Class StoredTemplate has an uninitialized property'
			. ' $never. Give it default value or assign it in the constructor.',
		'TwiceControl.php:22 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
			. ' TwiceTemplate::$second might not be assigned: render path TwiceControl::render() does not always assign'
			. ' it.',
	];

	private const TIPS = [
		'DynamicControl:27 $dynamicClass ',
		'EscapeControl:21 $handedOn ',
		'LooseSiteControl:21 $presenter LooseRunner.php:14 renders LooseSiteControl outside a presenter, where the template'
			. ' factory assigns no $presenter. The template is created in LooseSiteControl.php:20.',
		'MailPresenter:23 $body The template is created in MailPresenter.php:21.',
		'MissingControl:22 $title The template is created in MissingControl.php:20.',
		'NewControl:22 $presenter The template is created in NewControl.php:20.',
		'NoneControl:21 $control The template is created in NoneControl.php:20.',
		'StoredControl:20 $handedOn ',
		'TwiceControl:22 $second The template is created in TwiceControl.php:20.',
	];

	public function testTemplatesCreatedAtASiteAreJudgedAtTheirRenderCalls(): void
	{
		$scenario = self::scenario('template-properties-at-site');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$run = $scenario->settle();
			self::assertSame(implode("\n", self::EXPECTED), $run->getErrorText());
			$tips = [];
			$stored = unserialize(
				(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
				['allowed_classes' => false],
			);
			self::assertIsArray($stored);
			foreach ($stored['answers']['findings'] as $class => $findings) {
				foreach ($findings as $finding) {
					$tips[] = $class . ':' . ($finding['line'] ?? 0) . ' $' . $finding['property'] . ' '
						. (string) $finding['tip'];
				}
			}

			self::assertSame(self::TIPS, $tips);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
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
					'orisai.nette.latte.templateFactoryContainerLoader' => self::CONTAINER_LOADER,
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
				'SiteBaseTemplate' => <<<'PHP'
abstract class SiteBaseTemplate extends Template
{

	public Presenter $presenter;

	public Control $control;

	public Nette\Security\User $user;

	public string $baseUrl;

	public string $basePath;

	/** @var array<object> */
	public array $flashes = [];

	final public function __construct(Latte\Engine $latte)
	{
		parent::__construct($latte);
	}

}
PHP,
				'SitePresenter' => <<<'PHP'
abstract class SitePresenter extends Presenter
{

	private TemplateFactory $factory;

	private Latte\Engine $latte;

	public function __construct(TemplateFactory $factory, Latte\Engine $latte)
	{
		parent::__construct();
		$this->factory = $factory;
		$this->latte = $latte;
	}

	protected function createComponentBell(): BellControl
	{
		return new BellControl($this->factory);
	}

	protected function createComponentMissing(): MissingControl
	{
		return new MissingControl($this->factory);
	}

	protected function createComponentHelper(): HelperControl
	{
		return new HelperControl($this->factory);
	}

	protected function createComponentTwice(): TwiceControl
	{
		return new TwiceControl($this->factory);
	}

	protected function createComponentStored(): StoredControl
	{
		return new StoredControl($this->factory);
	}

	protected function createComponentNew(): NewControl
	{
		return new NewControl($this->latte);
	}

	protected function createComponentHanded(): HandedControl
	{
		return new HandedControl($this->factory);
	}

	protected function createComponentNone(): NoneControl
	{
		return new NoneControl($this->factory);
	}

	protected function createComponentDynamic(): DynamicControl
	{
		return new DynamicControl($this->factory, DynamicTemplate::class);
	}

}
PHP,
				'BellControl' => <<<'PHP'
/**
 * @property-read BellTemplate $template
 */
final class BellControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function formatTemplateClass(): string
	{
		return BellTemplate::class;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, BellTemplate::class);
		$template->setFile(__DIR__ . '/bell.latte');
		$template->unreadCount = 1;
		$template->render();
	}

}
PHP,
				'BellTemplate' => <<<'PHP'
final class BellTemplate extends SiteBaseTemplate
{

	public int $unreadCount;

}
PHP,
				'MissingControl' => <<<'PHP'
final class MissingControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, MissingTemplate::class);
		$template->count = 1;
		$template->render(__DIR__ . '/missing.latte');
	}

}
PHP,
				'MissingTemplate' => <<<'PHP'
final class MissingTemplate extends SiteBaseTemplate
{

	public int $count;

	public string $title;

}
PHP,
				'HelperControl' => <<<'PHP'
final class HelperControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		/** @var HelperTemplate $template */
		$template = $this->factory->createTemplate($this, HelperTemplate::class);
		$this->fill($template);
		$template->render(__DIR__ . '/helper.latte');
	}

	private function fill(HelperTemplate $template): void
	{
		$template->filled = true;
	}

}
PHP,
				'HelperTemplate' => <<<'PHP'
final class HelperTemplate extends SiteBaseTemplate
{

	public bool $filled;

}
PHP,
				'TwiceControl' => <<<'PHP'
final class TwiceControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, TwiceTemplate::class);
		$template->first = 1;
		echo $template->renderToString(__DIR__ . '/twice.latte');
		$template->second = 2;
		$template->render(__DIR__ . '/twice.latte');
	}

}
PHP,
				'TwiceTemplate' => <<<'PHP'
final class TwiceTemplate extends SiteBaseTemplate
{

	public int $first;

	public int $second;

}
PHP,
				'StoredControl' => <<<'PHP'
final class StoredControl extends Control
{

	private TemplateFactory $factory;

	private ?StoredTemplate $stored = null;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function prepare(): void
	{
		/** @var StoredTemplate $template */
		$template = $this->factory->createTemplate($this, StoredTemplate::class);
		$template->kept = 1;
		$this->stored = $template;
	}

	public function render(): void
	{
		if ($this->stored !== null) {
			$this->stored->render(__DIR__ . '/stored.latte');
		}
	}

}
PHP,
				'StoredTemplate' => <<<'PHP'
final class StoredTemplate extends Template
{

	public int $kept;

	public int $never;

}
PHP,
				'NewControl' => <<<'PHP'
final class NewControl extends Control
{

	private Latte\Engine $latte;

	public function __construct(Latte\Engine $latte)
	{
		$this->latte = $latte;
	}

	public function render(): void
	{
		$template = new NewTemplate($this->latte);
		$template->title = 't';
		$template->render(__DIR__ . '/new.latte');
	}

}
PHP,
				'NewTemplate' => <<<'PHP'
final class NewTemplate extends Template
{

	public string $title;

	public Presenter $presenter;

}
PHP,
				'HandedControl' => <<<'PHP'
final class HandedControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, HandedTemplate::class);
		$template->handed = 1;
		$template->render(__DIR__ . '/handed.latte');
	}

}
PHP,
				'HandedTemplate' => <<<'PHP'
final class HandedTemplate extends Template
{

	public int $handed;

}
PHP,
				'ParamMailer' => <<<'PHP'
final class ParamMailer
{

	public function send(HandedTemplate $template): string
	{
		return $template->renderToString(__DIR__ . '/handed.latte');
	}

}
PHP,
				'NoneControl' => <<<'PHP'
final class NoneControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate(null, NoneTemplate::class);
		$template->render(__DIR__ . '/none.latte');
	}

}
PHP,
				'NoneTemplate' => <<<'PHP'
final class NoneTemplate extends Template
{

	public Control $control;

	public Nette\Security\User $user;

}
PHP,
				'DynamicControl' => <<<'PHP'
final class DynamicControl extends Control
{

	private TemplateFactory $factory;

	/** @var class-string<Template> */
	private string $templateClass;

	/**
	 * @param class-string<Template> $templateClass
	 */
	public function __construct(TemplateFactory $factory, string $templateClass)
	{
		$this->factory = $factory;
		$this->templateClass = $templateClass;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, $this->templateClass);
		$template->render(__DIR__ . '/dynamic.latte');
	}

}
PHP,
				'MailPresenter' => <<<'PHP'
final class MailPresenter extends Presenter
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function actionSend(): void
	{
		$template = $this->factory->createTemplate(null, MailTemplate::class);
		$template->subject = 's';
		$this->sendJson(['body' => $template->renderToString(__DIR__ . '/mail.latte')]);
	}

}
PHP,
				'MailTemplate' => <<<'PHP'
final class MailTemplate extends Template
{

	public string $subject;

	public string $body;

	public string $baseUrl;

}
PHP,
				'LooseSiteControl' => <<<'PHP'
final class LooseSiteControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, LooseSiteTemplate::class);
		$template->render(__DIR__ . '/loose.latte');
	}

}
PHP,
				'LooseSiteTemplate' => <<<'PHP'
final class LooseSiteTemplate extends SiteBaseTemplate
{

}
PHP,
				'LooseRunner' => <<<'PHP'
final class LooseRunner
{

	public function run(TemplateFactory $factory): void
	{
		$control = new LooseSiteControl($factory);
		$control->render();
	}

}
PHP,
				'DynamicTemplate' => <<<'PHP'
final class DynamicTemplate extends Template
{

	public int $dynamic;

}
PHP,
				'TemplateSink' => <<<'PHP'
interface TemplateSink
{

	public function take(object $template): void;

}
PHP,
				'EscapeControl' => <<<'PHP'
final class EscapeControl extends Control
{

	private TemplateFactory $factory;

	private TemplateSink $sink;

	public function __construct(TemplateFactory $factory, TemplateSink $sink)
	{
		$this->factory = $factory;
		$this->sink = $sink;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, EscapeTemplate::class);
		$template->setFile(__DIR__ . '/escape.latte');
		$this->sink->take($template);
	}

}
PHP,
				'EscapeTemplate' => <<<'PHP'
final class EscapeTemplate extends Template
{

	public int $escaped;

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = "<?php declare(strict_types = 1);\n\n"
				. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Presenter;\n"
				. "use Nette\\Bridges\\ApplicationLatte\\Template;\nuse Nette\\Bridges\\ApplicationLatte\\TemplateFactory;\n\n"
				. $body . "\n";
		}

		foreach (
			['bell', 'missing', 'helper', 'twice', 'stored', 'new', 'handed', 'none', 'dynamic', 'mail', 'loose', 'escape']
				as $template
		) {
			$corpus[$template . '.latte'] = "ok\n";
		}

		$corpus['templates/Mail/send.latte'] = "ok\n";

		return $corpus;
	}

}
