<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_map;
use function basename;
use function explode;
use function file_get_contents;
use function sort;
use function sprintf;
use function str_replace;
use function strlen;
use function substr;
use const SORT_NATURAL;

/**
 * A checked exception a template lets out is reported at its line, by PHPStan's own switch, unless every way to render
 * the place leads through a {try}.
 */
final class CheckedExceptionsSpawnTest extends BaseTestCase
{

	private const IDENTIFIER = 'missingType.checkedException';

	private const MESSAGE = 'Checked exception TplChecked is thrown here and not caught in the template.';

	private const ADVICE = 'Put it in {try}, catch the exception in the called code, or declare the exception unchecked.';

	private const SNIPPET = ' A {try} around the snippet does not count, as an AJAX request renders the snippet alone.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('checked-exceptions');
		$this->project->write('src/classes.php', <<<'PHP'
<?php declare(strict_types = 1);

class TplChecked extends Exception
{

}

final class TplPaths
{

	public const Caught = 'caught.latte';

	public const Trying = 'trying.latte';

}

final class TplService
{

	/** @throws TplChecked */
	public function load(): string
	{
		return 'loaded';
	}

}

final class TplKid extends Nette\Application\UI\Control
{

	/** @throws TplChecked */
	public function render(): void
	{
	}

	public function renderQuiet(): void
	{
	}

	/** @throws TplChecked */
	protected function createComponentInner(): TplInner
	{
		return new TplInner();
	}

	protected function createComponentGeneral(): TplGeneral
	{
		return new TplGeneral();
	}

}

final class TplGeneral extends Nette\Application\UI\Control
{

	/** @throws TplChecked */
	protected function createComponent(string $name): TplKid
	{
		return new TplKid();
	}

}

final class TplInner extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write('src/TplBox.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template */
final class TplBox extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->service = new TplService();
		try {
			$this->template->render(__DIR__ . '/box.latte');
		} catch (TplChecked $e) {
			echo $e->getMessage();
		}
	}

	/** @throws TplChecked */
	protected function createComponentKid(): TplKid
	{
		return new TplKid();
	}

	protected function createComponentCalm(): TplKid
	{
		return new TplKid();
	}

	/** @throws TplChecked */
	protected function createComponentForm(): Nette\Application\UI\Form
	{
		return new Nette\Application\UI\Form();
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{array<string, string>, list<string>}>
	 */
	public static function dataTemplates(): iterable
	{
		yield 'calls, caught and not' => [
			['box' => "{\$service->load()}\n{try}{\$service->load()}{/try}\n{try}{\$service->load()}{else}{\$service->load()}{/try}\n"
				. "<b n:try>{\$service->load()}</b>\n"],
			['box.latte:1', 'box.latte:3'],
		];

		yield 'links, checked by the analysis of links' => [
			['box' => "{\$control->link('this')}{\$control->isLinkCurrent()}<a n:href=\"this\">x</a>{link this}"],
			[],
		];

		yield 'a component by its factory and its render method' => [
			['box' => "{control kid}\n{control calm}\n{control calm:quiet}\n{try}{control kid}{/try}\n"],
			[
				'box.latte:1 TplBox::createComponentKid() declares it.',
				'box.latte:1 TplKid::render() declares it.',
				'box.latte:2 TplKid::render() declares it.',
			],
		];

		yield 'a component of a component' => [
			['box' => "{control calm-inner}\n"],
			['box.latte:1 TplKid::createComponentInner() declares it.'],
		];

		yield 'a component in a variable' => [
			['box' => "{varType TplKid \$kid}\n{var \$kid = new TplKid()}\n{control \$kid}\n"],
			['box.latte:3 TplKid::render() declares it.'],
		];

		yield 'a component of a general factory' => [
			['box' => "{control calm-general-any:quiet}\n"],
			['box.latte:1 TplGeneral::createComponent() declares it.'],
		];

		yield 'a form and a read by offset' => [
			['box' => "{form form}{/form}\n"],
			['box.latte:1 TplBox::createComponentForm() declares it.'],
		];

		yield 'a component read before' => [
			['box' => "{var \$form = \$control['form']}\n{form form}{/form}\n"],
			['box.latte:1 TplBox::createComponentForm() declares it.'],
		];

		yield 'an included template' => [
			[
				'box' => "{try}{include 'caught.latte'}{/try}\n{include 'both.latte'}{try}{include 'both.latte'}{/try}\n",
				'caught' => "{varType TplService \$service}\n{\$service->load()}{include 'deeper.latte'}\n",
				'deeper' => "{varType TplService \$service}\n{\$service->load()}\n",
				'both' => "{varType TplService \$service}\n{\$service->load()}\n",
			],
			['both.latte:2'],
		];

		yield 'blocks' => [
			['box' => "{try}{include caught}{/try}\n{define caught}{\$service->load()}{/define}\n"
				. "{try}{block placed}{\$service->load()}{/block}{/try}\n"
				. "{try}{include both}{/try}{include both}\n{define both}{\$service->load()}{/define}\n"
				. "{define unused}{\$service->load()}{/define}\n"],
			['box.latte:5', 'box.latte:6'],
		];

		yield 'blocks of computed names' => [
			['box' => "{var \$name = 'a'}\n{try}{block \"x-\$name\"}{\$service->load()}{/block}{/try}\n"
				. "{block \"y-\$name\"}{\$service->load()}{/block}\n"],
			['box.latte:3'],
		];

		yield 'a template including itself' => [
			[
				'box' => "{try}{include 'tree.latte', depth: 0}{/try}\n",
				'tree' => "{varType TplService \$service}\n{varType int \$depth}\n{\$service->load()}\n"
					. "{if \$depth < 3}{include 'tree.latte', depth: \$depth + 1}{/if}\n",
			],
			[],
		];

		yield 'blocks of a layout and an import' => [
			[
				'box' => "{layout 'layout.latte'}\n{import 'blocks.latte'}\n"
					. "{block content}{\$service->load()}{try}{include imported}{/try}{/block}\n"
					. "{block side}{\$service->load()}{/block}\n",
				'layout' => "{try}{include content}{/try}\n{include side}\n",
				'blocks' => "{varType TplService \$service}\n{define imported}{\$service->load()}{/define}\n",
			],
			['box.latte:4'],
		];

		yield 'a block of a file' => [
			[
				'box' => "{try}{include one from 'blocks.latte'}{/try}\n{include two from 'blocks.latte'}\n",
				'blocks' => "{varType TplService \$service}\n{define one}{\$service->load()}{/define}\n"
					. "{define two}{\$service->load()}{/define}\n",
			],
			['blocks.latte:3'],
		];

		yield 'targets given by a constant' => [
			[
				'box' => "{try}{include TplPaths::Caught}{/try}\n"
					. "{embed file TplPaths::Trying}{block slot}{\$service->load()}{/block}{/embed}\n",
				'caught' => "{varType TplService \$service}\n{\$service->load()}\n",
				'trying' => "{try}{block slot}{/block}{/try}\n",
			],
			[],
		];

		yield 'the block of the layout by {include parent}' => [
			[
				'box' => "{layout 'layout.latte'}\n"
					. "{block caught}{try}{include parent}{/try}{/block}\n{block bare}{include parent}{/block}\n",
				'layout' => "{varType TplService \$service}\n{try}{block caught}{\$service->load()}{/block}{/try}\n"
					. "{block bare}{\$service->load()}{/block}\n",
			],
			['layout.latte:3'],
		];

		yield 'a block including itself' => [
			['box' => "{varType int \$depth}\n{define tree, int \$depth}{\$service->load()}"
				. "{if \$depth < 3}{include this, \$depth + 1}{/if}{/define}\n{try}{include tree, 0}{/try}\n"],
			[],
		];

		yield 'an embedded template' => [
			[
				'box' => "{try}{embed 'plain.latte'}{block slot}{\$service->load()}{/block}{/embed}{/try}\n"
					. "{embed 'plain.latte'}{block slot}{\$service->load()}{/block}{/embed}\n"
					. "{embed 'trying.latte'}{block slot}{\$service->load()}{/block}{/embed}\n",
				'plain' => "{block slot}{/block}\n",
				'trying' => "{try}{block slot}{/block}{/try}\n",
			],
			['box.latte:2'],
		];
	}

	/**
	 * @param array<string, string> $templates
	 * @param list<string> $expected
	 *
	 * @dataProvider dataTemplates
	 */
	public function testAnExceptionLeavingTheTemplateIsReportedAtItsLine(array $templates, array $expected): void
	{
		$this->writeTemplates($templates);

		self::assertSame(
			array_map(static fn (string $finding): string => self::finding($finding), $expected),
			$this->analyse(true),
		);
	}

	public function testTheTipOfASnippetSaysWhyATryAroundItDoesNotCount(): void
	{
		$this->writeTemplates(['box' => '{try}{snippet part}{$service->load()}{/snippet}{/try}']);

		self::assertSame([self::finding('box.latte:1') . self::SNIPPET], $this->analyse(true));
	}

	public function testNothingIsReportedWithTheSwitchOff(): void
	{
		$this->writeTemplates(['box' => "{\$service->load()}\n{control kid}\n"]);

		self::assertSame([], $this->analyse(false));
	}

	public function testATryAddedInATemplateFurtherUpReachesAWarmRun(): void
	{
		$this->writeTemplates([
			'box' => "{include 'middle.latte'}\n",
			'middle' => "{include 'part.latte'}\n",
			'part' => "{varType TplService \$service}\n{\$service->load()}\n",
		]);
		self::assertSame([self::finding('part.latte:2')], $this->analyse(true));

		$this->writeTemplates(['box' => "{try}{include 'middle.latte'}{/try}\n"]);
		self::assertSame([], $this->analyse(true));

		$this->writeTemplates(['box' => "{include 'middle.latte'}\n"]);
		self::assertSame([self::finding('part.latte:2')], $this->analyse(true));
	}

	public function testATryAddedInTheLayoutReachesAWarmRun(): void
	{
		$this->writeTemplates([
			'box' => "{layout 'layout.latte'}\n{block content}{\$service->load()}{/block}\n",
			'layout' => "{include content}\n",
		]);
		self::assertSame([self::finding('box.latte:2')], $this->analyse(true));

		$this->writeTemplates(['layout' => "{try}{include content}{/try}\n"]);
		self::assertSame([], $this->analyse(true));

		$this->writeTemplates(['layout' => "{include content}\n"]);
		self::assertSame([self::finding('box.latte:2')], $this->analyse(true));
	}

	public function testAThrowsTagAddedToAFactoryReachesAWarmRun(): void
	{
		$factory = "<?php declare(strict_types = 1);\n\ntrait TplFactory\n{\n\n\t%sprotected function"
			. " createComponentTraited(): TplInner\n\t{\n\t\treturn new TplInner();\n\t}\n\n}\n";
		$box = (string) file_get_contents($this->project->path('src/TplBox.php'));
		$this->project->write('src/TplBox.php', str_replace("Control\n{\n", "Control\n{\n\n\tuse TplFactory;\n", $box));
		$this->project->write('src/TplFactory.php', sprintf($factory, ''));
		$this->writeTemplates(['box' => "{control traited}\n"]);
		self::assertSame([], $this->analyse(true));

		$this->project->write('src/TplFactory.php', sprintf($factory, "/** @throws TplChecked */\n\t"));
		self::assertSame(
			[self::finding('box.latte:1 TplBox::createComponentTraited() declares it.')],
			$this->analyse(true),
		);
	}

	/**
	 * @param string $place the template and the line, with what declares the exception behind a space
	 */
	private static function finding(string $place): string
	{
		[$line, $origin] = explode(' ', $place, 2) + [1 => null];

		return $line . ' ' . self::MESSAGE . ' | ' . ($origin === null ? '' : $origin . ' ') . self::ADVICE;
	}

	/**
	 * @param array<string, string> $templates
	 */
	private function writeTemplates(array $templates): void
	{
		foreach ($templates as $name => $content) {
			$this->project->write('src/' . $name . '.latte', $content);
		}
	}

	/**
	 * @return list<string> the findings of templates with their tips
	 */
	private function analyse(bool $reported): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'exceptions' => [
					'checkedExceptionClasses' => ['TplChecked', 'Nette\Application\UI\InvalidLinkException'],
					'check' => ['missingCheckedExceptionInThrows' => $reported],
				],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (
				substr($message['file'], -strlen('.latte')) !== '.latte'
				|| ($message['identifier'] !== self::IDENTIFIER && $message['identifier'] !== 'catch.neverThrown')
			) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		sort($findings, SORT_NATURAL);

		return $findings;
	}

}
