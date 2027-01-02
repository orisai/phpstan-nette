<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Portability;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_values;
use function dirname;
use function sort;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use const DIRECTORY_SEPARATOR;

/**
 * A small application analysed alike on every operating system and with every line ending.
 *
 * @group windows
 */
final class PortabilitySpawnTest extends BaseTestCase
{

	private const LAYOUT = <<<'LATTE'
{varType string $title}
<title>{$title}</title>
{include content}
{include '_part.latte', count: 'many'}
LATTE;

	private const PAGE = <<<'LATTE'
{* a comment
	of more lines *}
{varType string $name}
<a
	class="a"
	n:href="nope!"
	title="{$undefined}"
>{$name}</a>
{block content}
	{include '../_part.latte', count: 'many'}
	{include './row.latte', count: 1}
	{include '../absent.latte'}
	{control panel}
	{control gone}
	{form form}
		{input name}
		{input gone}
	{/form}
{/block}
LATTE;

	private const PART = <<<'LATTE'
{varType int $count}

{$count->name}
LATTE;

	private const PRESENTER = <<<'PHP'
<?php declare(strict_types = 1);

final class HomePresenter extends \Nette\Application\UI\Presenter
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function renderDefault(): void
	{
		$this->template->name = 1;
		$this->template->title = 'title';
	}

	protected function createComponentPanel(): Panel
	{
		return new Panel();
	}

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('name');
		$form['none'];

		return $form;
	}

}

PHP;

	private const AUTOLOAD = <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	$file = __DIR__ . '/src/' . $class . '.php';
	if (is_file($file)) {
		require $file;
	}
});

PHP;

	private const CONTAINER = <<<'PHP'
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

PHP;

	private const PANEL = <<<'PHP'
<?php declare(strict_types = 1);

final class Panel extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/templates/panel.latte');
		$this->getTemplate()->render();
	}

}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('portability', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'var');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideLineEndings(): iterable
	{
		yield 'LF' => ["\n"];
		yield 'CRLF' => ["\r\n"];
	}

	/**
	 * @dataProvider provideLineEndings
	 */
	public function testAnApplication(string $lineEnding): void
	{
		$this->write($lineEnding);

		self::assertSame(self::findings(), $this->analyse());
		self::assertSame(self::findings(), $this->analyse(), 'the run after, its result cache kept');
	}

	public function testAnEdit(): void
	{
		$this->write("\n");
		self::assertSame(self::findings(), $this->analyse());

		$edited = str_replace('{$name}', '{$renamed}', self::PAGE);
		$this->project->write('editor/default.latte', $edited);
		$expected = self::findings();
		$expected[] = 'templates/Home/default.latte:8 variable.undefined Undefined variable: $renamed';
		sort($expected);
		$page = 'src' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'Home' . DIRECTORY_SEPARATOR
			. 'default.latte';
		self::assertSame(
			$expected,
			$this->analyse([
				'--tmp-file',
				$this->project->path('editor' . DIRECTORY_SEPARATOR . 'default.latte'),
				'--instead-of',
				$this->project->path($page),
			]),
			'held by an editor',
		);

		$this->project->write($page, $edited);
		self::assertSame($expected, $this->analyse(), 'saved');

		$this->project->write('src/templates/_part.latte', "{varType string \$count}\n");
		self::assertSame(
			array_values(array_filter(
				$expected,
				static fn (string $finding): bool => strpos($finding, '_part.latte') === false,
			)),
			$this->analyse(),
			'an included template changed',
		);
	}

	/**
	 * @return list<string>
	 */
	private static function findings(): array
	{
		$passed = ' orisai.nette.latte.includeTypeMismatch Variable $count provided as string does not match declared type'
			. " int in 'src/templates/_part.latte'.";
		// Latte 2 places an n:attribute on the line its element starts on.
		$attributeLine = InstalledVersionsGuard::latteMajor() === 2 ? 4 : 6;

		return [
			'HomePresenter.php:26 expr.resultUnused Expression "$form[\'none\']" on a separate line does not do anything.',
			"HomePresenter.php:26 orisai.nette.component.noSuchComponent Form component 'none' does not exist.",
			'templates/@layout.latte:4' . $passed,
			'templates/Home/default.latte:10' . $passed,
			"templates/Home/default.latte:12 orisai.nette.latte.unknownInclude Include target 'src/templates/absent.latte'"
				. ' does not exist.',
			"templates/Home/default.latte:14 orisai.nette.component.noSuchComponent Component 'gone' does not exist on"
				. ' HomePresenter.',
			"templates/Home/default.latte:17 orisai.nette.component.noSuchComponent Control 'gone' does not exist on form"
				. " 'form' (HomePresenter).",
			'templates/Home/default.latte:3 orisai.nette.latte.renderTypeMismatch Variable $name (string) does not accept'
				. ' int.',
			'templates/Home/default.latte:' . $attributeLine . " orisai.nette.link.signalNotFound Link destination 'nope!'"
				. " names signal 'nope', but HomePresenter has no public method handleNope().",
			'templates/Home/default.latte:7 variable.undefined Undefined variable: $undefined',
			'templates/_part.latte:3 property.nonObject Cannot access property $name on int.',
			"templates/panel.latte:2 orisai.nette.link.signalNotFound Link destination 'nope!' names signal 'nope', but"
				. ' Panel has no public method handleNope().',
			'templates/unused.latte:1 orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches'
				. ' this template file.',
		];
	}

	private function write(string $lineEnding): void
	{
		foreach ([
			'autoload.php' => self::AUTOLOAD,
			'container.php' => self::CONTAINER,
			'src/HomePresenter.php' => self::PRESENTER,
			'src/Panel.php' => self::PANEL,
			'src/templates/@layout.latte' => self::LAYOUT,
			'src/templates/_part.latte' => self::PART,
			'src/templates/panel.latte' => "text\n{link nope!}\n",
			'src/templates/Home/default.latte' => self::PAGE,
			'src/templates/Home/row.latte' => "{varType int \$count}\n{\$count}\n",
			'src/templates/unused.latte' => "text\n",
		] as $file => $content) {
			$this->project->write($file, str_replace("\n", $lineEnding, $content));
		}
	}

	/**
	 * @param list<string> $arguments
	 * @return list<string>
	 */
	private function analyse(array $arguments = []): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'projectType' => 'closed',
				'bootstrapFiles' => [dirname(__DIR__, 2) . '/autoload.php', $this->project->path('autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
							'templateFactoryContainerLoader' => $this->project->path('container.php'),
						],
					],
				],
			],
			['src'],
			[],
			$arguments,
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$file = substr($message['file'], strlen($this->project->path('src')) + 1);
			$findings[] = str_replace(DIRECTORY_SEPARATOR, '/', $file) . ':' . $message['line'] . ' '
				. $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
