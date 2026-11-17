<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;
use function implode;
use function str_replace;
use const PHP_VERSION_ID;

// A consumer as it runs: the project analysed as PHP 7.4 on a PHP 7.4 runtime (the installed vendor of a PHP 8 runtime
// needs PHP 8 itself), its vendor holding PHP 8 code, a class whose parent the
// installed packages do not have and an internal class, a template handed to each, and a bootstrap autoloader that
// loads whatever is asked for at runtime, a mailer whose template is rendered outside the trace, and a presenter
// building a template per action and handing it to a response whose send() renders it, and a grid whose vendor columns
// keep it. Nothing crashes, the findings are the traced ones - what the mailer assigns behind a throwing guard stays
// certain, what an action assigns on the template it builds is certain in that template's file and nowhere else, what
// a column does to its grid's template is seen -, and a warm run over the unchanged tree analyses nothing.
final class VendorFollowingWarmRunTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/../Integration/Fixtures/integration.neon';

	private const EXPECTED = [
		'ScratchUsage.php:6 :: shipmonk.deadMethod :: Unused ScratchUsage::make',
		'columns.latte:2 :: variable.undefined :: Undefined variable: $notByColumn',
		'detail.latte:3 :: variable.undefined :: Undefined variable: $download',
		'download.latte:3 :: arguments.count :: Method ScratchDownloadPresenter::formatDescription() invoked with 2 parameters, 1 required.',
		'help.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $news might not be defined. | Action \'help\' of ScratchDocumentPresenter assigns it only conditionally in ScratchDocumentPresenter::actionHelp().',
		'help.latte:3 :: variable.undefined :: Undefined variable: $title',
		'mail.latte:2 :: variable.undefined :: Undefined variable: $unassigned',
		'native.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $elsewhere might not be defined. | Its renderer ScratchVendorControl hands the template to code the trace does not read in ScratchVendorControl::renderNative(), so the variables of this template are not known completely.',
		'php8.latte:2 :: variable.undefined :: Undefined variable: $missing',
		'preview.latte:2 :: variable.undefined :: Undefined variable: $download',
	];

	// On a PHP 7.4 runtime PHPStan itself does not reflect the PHP 8 class: the call is one the trace cannot resolve.
	private const EXPECTED_ON_PHP7 = [
		'ScratchUsage.php:6 :: shipmonk.deadMethod :: Unused ScratchUsage::make',
		'ScratchVendorControl.php:11 :: class.notFound :: Call to method fill() on an unknown class Php8Filler.',
		'ScratchVendorControl.php:11 :: class.notFound :: Instantiated class Php8Filler not found.',
		'columns.latte:2 :: variable.undefined :: Undefined variable: $notByColumn',
		'detail.latte:3 :: variable.undefined :: Undefined variable: $download',
		'download.latte:3 :: arguments.count :: Method ScratchDownloadPresenter::formatDescription() invoked with 2 parameters, 1 required.',
		'help.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $news might not be defined. | Action \'help\' of ScratchDocumentPresenter assigns it only conditionally in ScratchDocumentPresenter::actionHelp().',
		'help.latte:3 :: variable.undefined :: Undefined variable: $title',
		'mail.latte:2 :: variable.undefined :: Undefined variable: $unassigned',
		'native.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $elsewhere might not be defined. | Its renderer ScratchVendorControl hands the template to code the trace does not read in ScratchVendorControl::renderNative(), so the variables of this template are not known completely.',
		'php8.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $fromPhp8 might not be defined. | Its renderer ScratchVendorControl hands the template to code the trace does not read in ScratchVendorControl::renderPhp8(), so the variables of this template are not known completely.',
		'php8.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $missing might not be defined. | Its renderer ScratchVendorControl hands the template to code the trace does not read in ScratchVendorControl::renderPhp8(), so the variables of this template are not known completely.',
		'preview.latte:2 :: variable.undefined :: Undefined variable: $download',
	];

	public function testFollowedVendorCodeNeverCrashesAndAWarmRunAnalysesNothing(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scenario = InvalidationScenario::create(
			$projectRoot,
			'latte-vendor-following',
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				self::REAL_CONFIG_PATH,
				$paths,
				$tmpDir,
				[
					'phpVersion' => PHP_VERSION_ID < 80000 ? 70400 : PHP_VERSION_ID - PHP_VERSION_ID % 100,
					'scanDirectories' => [dirname($paths[0]) . '/vendorlike'],
					'orisai.nette.latte.discovery.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => $paths[0] . '/discovery',
					'orisai.nette.latte.firstPartyPaths' => [$paths[0]],
				],
				[dirname($paths[0]) . '/bootstrap.php'],
			)->getConfigPath(),
		)->spawnWorkers();

		try {
			$this->seed($scenario, $projectRoot);

			$cold = $scenario->settle();
			self::assertSame(
				implode("\n", PHP_VERSION_ID < 80000 ? self::EXPECTED_ON_PHP7 : self::EXPECTED),
				$cold->getErrorText(),
				$cold->getDiagnostics(),
			);

			$warm = $scenario->run();
			self::assertSame(
				[],
				$warm->getAnalysedFiles(),
				'a warm run on an unchanged tree must re-analyse nothing: ' . implode(', ', $warm->getAnalysedFiles()),
			);
			self::assertSame($cold->getErrorText(), $warm->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}// PHP 8 vendor code is followed; the class with a missing parent too, as far as its own body; the internal class is
	// not read.


	private function seed(InvalidationScenario $scenario, string $projectRoot): void
	{
		$scratchDir = $scenario->getScratchDir();

		FileSystem::write($scratchDir . '/bootstrap.php', str_replace('{{ROOT}}', $projectRoot, <<<'PHP'
<?php declare(strict_types = 1);

require_once '{{ROOT}}/tests/autoload.php';

spl_autoload_register(static function (string $class): void {
	foreach ([__DIR__ . '/src/', __DIR__ . '/vendorlike/'] as $dir) {
		if (is_file($dir . $class . '.php')) {
			require_once $dir . $class . '.php';

			return;
		}
	}
});

PHP));

		FileSystem::write($scratchDir . '/vendorlike/Php8Filler.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Php8Filler
{

	public function __construct(private string $value)
	{
	}

	public function fill(Nette\Bridges\ApplicationLatte\Template $template): static
	{
		$template->fromPhp8 = match ($this->value) {
			'x' => 1,
			default => 2,
		};

		return $this;
	}

}

PHP);

		FileSystem::write($scratchDir . '/vendorlike/ScratchPdfResponse.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchPdfResponse implements Nette\Application\Response
{

	private Nette\Application\UI\Template $template;

	public function __construct(Nette\Application\UI\Template $template)
	{
		$this->template = $template;
	}

	public function send(Nette\Http\IRequest $httpRequest, Nette\Http\IResponse $httpResponse): void
	{
		echo $this->template->renderToString();
	}

}

PHP);

		FileSystem::write($scratchDir . '/vendorlike/ScratchColumn.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchColumn
{

	private Nette\Application\UI\Control $grid;

	public function __construct(Nette\Application\UI\Control $grid)
	{
		$this->grid = $grid;
	}

	public function render(): void
	{
		$template = $this->grid->getTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->byColumn = 1;
	}

}

PHP);

		FileSystem::write($scratchDir . '/vendorlike/MissingParentFiller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class MissingParentFiller extends NotInstalledBase
{

	public function fill(Nette\Bridges\ApplicationLatte\Template $template): void
	{
		$template->fromMissingParent = 1;
	}

}

PHP);

		$scenario->write('ScratchVendorControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class ScratchVendorControl extends Nette\Application\UI\Control
{

	public function renderPhp8(): void
	{
		(new Php8Filler('x'))->fill($this->template);
		$this->template->render(__DIR__ . '/php8.latte');
	}

	public function renderMissingParent(): void
	{
		(new MissingParentFiller())->fill($this->template);
		$this->template->render(__DIR__ . '/parent.latte');
	}

	public function renderNative(): void
	{
		(new ArrayObject())->append($this->template);
		$this->template->render(__DIR__ . '/native.latte');
	}

}

PHP);
		$scenario->write('ScratchColumnGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class ScratchColumnGrid extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$column = new ScratchColumn($this);
		$column->render();
		$this->template->render(__DIR__ . '/columns.latte');
	}

}

PHP);
		$scenario->write('ScratchContentControl.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class ScratchContentControl extends Nette\Application\UI\Control
{

	private Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory;

	public function __construct(Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		$template = $this->templateFactory->createTemplate($this);
		is_file((string) (new ReflectionClass($this))->getFileName());

		return $template;
	}

	public function render(): void
	{
		$this->getTemplate()->render();
	}

}

PHP);
		$scenario->write('ScratchAttachmentsControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAttachmentsControl extends ScratchContentControl
{

	public int $projectId = 1;

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		$template = parent::createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/attachments.latte');
		$files = $this->files();
		$template->files = $files[$this->projectId];
		$template->projectId = $this->projectId;
		$template->getLatte()->addFilter('stamp', fn (string $value): string => strtoupper($value));
		$template->thumbnail = fn (int $id): string => (string) $id;

		return $template;
	}

	/**
	 * @return array<int, string>
	 */
	private function files(): array
	{
		return [1 => 'a'];
	}

}

PHP);
		$scenario->write('ScratchEventGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class ScratchEventGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array $onRedraw = [];

	public function render(): void
	{
		if ($this->getPresenter()->isAjax()) {
			$this->redrawControl('tbody');
			$this->onRedraw();
		}

		$this->template->afterEvent = 1;
		$this->template->render(__DIR__ . '/grid.latte');
	}

}

PHP);
		$scenario->write('ScratchUsage.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchUsage
{

	public function make(
		Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory,
		Nette\Bridges\ApplicationLatte\Template $template
	): int
	{
		(new ScratchMailer($template))->prepare('Welcome');
		$attachments = new ScratchAttachmentsControl($templateFactory);
		$grid = new ScratchEventGrid();

		return $attachments->projectId + count($grid->onRedraw);
	}

}

PHP);
		$scenario->write('ScratchMailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchMailer
{

	public Nette\Bridges\ApplicationLatte\Template $template;

	public function __construct(Nette\Bridges\ApplicationLatte\Template $template)
	{
		$this->template = $template;
	}

	public function prepare(string $subject): Nette\Bridges\ApplicationLatte\Template
	{
		if ($subject === '') {
			throw new InvalidArgumentException('A subject is required.');
		}

		$this->template->setFile(__DIR__ . '/mail.latte');
		$this->template->subject = $subject;
		$this->template->addFilter('shout', fn (string $value): string => strtoupper($value));

		return $this->template;
	}

}

PHP);
		$scenario->write('ScratchProjectPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class ScratchProjectPresenter extends Nette\Application\UI\Presenter
{

	use ScratchDescriptionHelper;

	public function renderDefault(): void
	{
		$this->template->logo = 'logo';
		$this->template->news = 'news';
		$this->template->setFile(__DIR__ . '/download.latte');
	}

}

PHP);
		$scenario->write('ScratchDocumentPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchDocumentPresenter extends Nette\Application\UI\Presenter
{

	public bool $signedIn = false;

	protected function startup(): void
	{
		parent::startup();
		if (!$this->signedIn) {
			$this->redirect('Sign:in');
		}
	}

	public function actionHelp(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/help.latte');
		$template->download = true;
		if ($id > 1) {
			$template->news = $id;
		}

		$this->sendResponse(new ScratchPdfResponse($template));
	}

	public function actionPreview(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/preview.latte');
		if ($id === 0) {
			$this->error();
		}

		$template->title = 'preview';
		$this->sendResponse(new Nette\Application\Responses\TextResponse($template));
	}

}

PHP);
		$scenario->write('ScratchDescriptionHelper.php', <<<'PHP'
<?php declare(strict_types = 1);

trait ScratchDescriptionHelper
{

	public function formatDescription(string $description): string
	{
		return $description;
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		$template = parent::createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->addFilter('formatDescription', [$this, 'formatDescription']);

		return $template;
	}

}

PHP);
		$scenario->write('ScratchDownloadPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchDownloadPresenter extends Nette\Application\UI\Presenter
{

	use ScratchDescriptionHelper {
		createTemplate as public traitCreateTemplate;
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		$template = $this->traitCreateTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->logo = 'logo';

		return $template;
	}

	public function actionReadHelp(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/download.latte');
		$template->news = (string) $id;
		$this->sendPdf($template);
	}

	public function actionReadDetail(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/detail.latte');
		$template->news = (string) $id;
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}

	private function sendPdf(Nette\Application\UI\Template $template): void
	{
		$pdf = new ScratchPdfResponse($template);
		$this->sendResponse($pdf);
	}

}

PHP);
		$scenario->write(
			'download.latte',
			"{\$logo}\n{\$news|formatDescription}\n{\$news|formatDescription:'extra'}\n",
		);
		$scenario->write('detail.latte', "{\$logo}\n{\$news|formatDescription}\n{\$download}\n");
		$scenario->write('help.latte', "{\$download}\n{\$news}\n{\$title}\n");
		$scenario->write('preview.latte', "{\$title}\n{\$download}\n");
		$scenario->write('mail.latte', "{\$subject|shout}\n{\$unassigned}\n");
		$scenario->write('attachments.latte', "{\$files|stamp}\n{\$projectId}\n{\$thumbnail(1)}\n");
		$scenario->write('grid.latte', "{\$afterEvent}\n");
		$scenario->write('columns.latte', "{\$byColumn}\n{\$notByColumn}\n");
		$scenario->write('php8.latte', "{\$fromPhp8}\n{\$missing}\n");
		$scenario->write('parent.latte', "{\$fromMissingParent}\n");
		$scenario->write('native.latte', "{\$elsewhere}\n");
	}

}
