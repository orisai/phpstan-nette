<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\DeadCode;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DetectorLatteProvider;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sort;
use function str_replace;
use function strpos;

/**
 * The template-class property reads and writes TemplateUsageProvider gives shipmonk/dead-code-detector for the
 * variables templates read and the factory and render calls write.
 */
final class TemplateUsageProviderSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-usage-provider');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTemplateReadsAndFrameworkWritesAreUsages(): void
	{
		$this->writeProject();

		self::assertSame(
			[
				'DeclaredTemplate.php:10 shipmonk.deadProperty.neverRead Property DeclaredTemplate::$unread is never read',
				'ListedTemplate.php:6 shipmonk.deadProperty.neverRead Property ListedTemplate::$listed is never read',
				'ListedTemplate.php:8 shipmonk.deadProperty.neverRead Property ListedTemplate::$addedTwice is never read',
				'ListedTemplate.php:8 shipmonk.deadProperty.neverWritten Property ListedTemplate::$addedTwice is never written',
				'OrphanTemplate.php:8 shipmonk.deadProperty.neverRead Property OrphanTemplate::$unread is never read',
				'PairedTemplate.php:14 shipmonk.deadProperty.neverRead Property PairedTemplate::$unread is never read',
				'PairedTemplate.php:18 shipmonk.deadProperty.neverRead Property PairedTemplate::$dynamic is never read',
				'PairedTemplate.php:8 shipmonk.deadProperty.neverRead Property PairedTemplate::$user is never read',
			],
			$this->findings(),
		);
	}

	/** A warm run after an edit adding a read agrees with a cold one on the usages. */
	public function testATemplateEditChangesTheUsagesOnAWarmRun(): void
	{
		$this->writeProject();
		$before = $this->findings();

		$this->project->write('src/paired.latte', "{\$title} {\$unread}\n{include 'partial.latte'}\n");
		$warm = $this->findings();
		self::assertSame($this->findings('tmp-cold'), $warm);
		self::assertNotSame($before, $warm);
		self::assertNotContains(
			'PairedTemplate.php:14 shipmonk.deadProperty.neverRead Property PairedTemplate::$unread is never read',
			$warm,
		);
	}

	private function writeProject(): void
	{
		$this->project->write('src/PairedTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PairedTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public Nette\Application\UI\Control $control;

	public Nette\Security\User $user;

	public string $title = '';

	public string $partial;

	public string $unread = '';

	public string $added;

	public string $dynamic = '';

}

PHP);
		$this->project->write('src/PairedControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read PairedTemplate $template
 */
final class PairedControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->title = 'a';
		$this->template->unread = 'b';
		$this->template->dynamic = 'e';
		$this->template->renderToString(__DIR__ . '/paired.latte', ['added' => 'd']);
		$this->template->render(__DIR__ . '/paired.latte', ['partial' => 'c']);
	}

}

PHP);
		$this->project->write('src/paired.latte', "{\$title} {\$control->getName()}\n{include 'partial.latte'}\n");
		$this->project->write(
			'src/partial.latte',
			"{\$partial} {\$added}\n{var \$name = 'dynamic'}\n{=get_defined_vars()[\$name]}\n",
		);
		$this->writeListed();

		$this->project->write('src/DeclaredTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class DeclaredTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public string $shown = '';

	public string $inherited = '';

	public string $unread = '';

}

PHP);
		$this->project->write('src/DeclaredControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class DeclaredControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/declared.latte');
		$template->render();
	}

	public function fill(DeclaredTemplate $template): void
	{
		$template->shown = 'a';
		$template->inherited = 'b';
		$template->unread = 'c';
	}

}

PHP);
		$this->project->write(
			'src/declared.latte',
			"{templateType DeclaredTemplate}\n{\$shown}\n{include 'declared-partial.latte'}\n",
		);
		$this->project->write('src/declared-partial.latte', "{\$inherited}\n");
		$this->project->write('src/OrphanTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OrphanTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public string $seen = '';

	public string $unread = '';

	public static function fill(self $template): void
	{
		$template->seen = 'a';
		$template->unread = 'b';
	}

}

PHP);
		$this->project->write('src/orphan.latte', "{templateType OrphanTemplate}\n{\$seen}\n");
		$this->writeInherited();
	}

	/** A factory variable declared by a parent of two template classes, and render calls of no template. */
	private function writeInherited(): void
	{
		$this->project->write('src/LayoutTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class LayoutTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public string $basePath = '';

}

PHP);
		$this->project->write('src/PageTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PageTemplate extends LayoutTemplate
{

}

PHP);
		$this->project->write('src/OtherPageTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherPageTemplate extends LayoutTemplate
{

}

PHP);
		$this->project->write('src/page.latte', "{templateType PageTemplate}\n{\$basePath}\n");
		$this->project->write('src/other-page.latte', "{templateType OtherPageTemplate}\n{include 'page.latte'}\n");
		$this->project->write('src/Renderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Renderer
{

	public function render(): void
	{
	}

	public function renderBy(Nette\Bridges\ApplicationLatte\Template $template, string $method): void
	{
		$template->$method();
		$this->render();
	}

}

PHP);
	}

	private function writeListed(): void
	{
		$this->project->write('src/ListedTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ListedTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public string $listed;

	public string $addedTwice;

	/**
	 * @param array<string, mixed> $params
	 */
	public function setParameters(array $params): self
	{
		return $this;
	}

	/**
	 * @param mixed $value
	 */
	public function add(string $name, $value): self
	{
		throw new LogicException("The variable '$name' already exists.");
	}

}

PHP);
		$this->project->write('src/ListedControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read ListedTemplate $template
 */
final class ListedControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->setParameters(['listed' => 'a']);
		$this->template->add('addedTwice', 'b');
	}

}

PHP);
	}

	/** With the detector's own Latte usage provider on, no template class property is reported never read. */
	public function testTheDetectorsOwnLatteProviderReadsEveryTemplateProperty(): void
	{
		if (!DetectorLatteProvider::exists()) {
			self::markTestSkipped('The Latte usage provider is new in shipmonk/dead-code-detector 1.5');
		}

		$this->writeProject();

		self::assertSame(
			['ListedTemplate.php:8 shipmonk.deadProperty.neverWritten Property ListedTemplate::$addedTwice is never written'],
			$this->findings('tmp', true),
		);
	}

	/**
	 * @return list<string>
	 */
	private function findings(string $tmpDir = 'tmp', bool $detectorsLatteProvider = false): array
	{
		$root = dirname(__DIR__, 4);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + DetectorLatteProvider::switched($detectorsLatteProvider) + [
				'fileExtensions' => ['php', 'latte'],
				'tmpDir' => $this->project->path($tmpDir),
				'bootstrapFiles' => [$root . '/tests/autoload.php', $this->project->path('src/autoload.php')],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true, 'storePath' => $this->project->path(
								$tmpDir . '-discovery',
							)],
						],
					],
				],
			],
			['src'],
			[],
			[],
			[$this->project->extensionConfig(), $root . '/config/dead-code.neon'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'shipmonk.deadProperty.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
			}
		}

		sort($findings);

		return $findings;
	}

}
