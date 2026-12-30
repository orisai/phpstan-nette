<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteLink;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DisabledSandbox;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function explode;
use function lcfirst;
use function sort;
use function str_replace;

/**
 * A template another one renders is rendered by the renderers of that one: its links, components and factory variables
 * are judged as if they stood in the including template.
 */
final class IncludedTemplateLinksSpawnTest extends BaseTestCase
{

	private const LINKS = "<a n:href=\"save!\">a</a>\n<a href=\"{link nope!}\">b</a>\n";

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('included-template-links');
		$this->project->write(
			'autoload.php',
			"<?php declare(strict_types = 1);\n\nspl_autoload_register(static function (string \$class): void {\n"
				. "\tif (is_file(__DIR__ . \"/src/\$class.php\")) {\n\t\trequire __DIR__ . \"/src/\$class.php\";\n\t}\n});\n",
		);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAPartialOfAControl(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', self::LINKS);

		self::assertSame(['_part.latte:2 ' . self::missing('Panel')], $this->analyse());
	}

	public function testAChangeOfARendererOrOfAnIncludeReachesThePartialOnAWarmRun(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n");
		$this->control('Box', "text\n");
		$this->project->write('src/_part.latte', "{link nope!}\n");
		self::assertSame(['_part.latte:1 ' . self::missing('Panel')], $this->analyse());

		$this->control('Panel', "{include '_part.latte'}\n", "\tpublic function handleNope(): void\n\t{\n\t}\n");
		self::assertSame([], $this->analyse());

		$this->project->write('src/box.latte', "{include '_part.latte'}\n");
		self::assertSame(
			[
				"_part.latte:1 orisai.nette.link.possiblySignalNotFound Link destination 'nope!' names signal 'nope', but Box"
					. ' has no public method handleNope().',
			],
			$this->analyse(),
		);
	}

	public function testAPartialOfTwoControlsIsJudgedForEach(): void
	{
		$this->control('Panel', "{include '_part.latte', other: 1}\n");
		$this->control('Box', "{include '_part.latte'}\n", '');
		$this->project->write('src/_part.latte', self::LINKS);

		self::assertSame(
			[
				"_part.latte:1 orisai.nette.link.possiblySignalNotFound Link destination 'save!' names signal 'save', but Box"
					. ' has no public method handleSave().',
				'_part.latte:2 ' . self::missing('Box'),
				'_part.latte:2 ' . self::missing('Panel'),
			],
			$this->analyse(),
		);
	}

	public function testAPartialRenderedByAControlItself(): void
	{
		$this->control('Panel', "{include 'box.latte'}\n");
		$this->control('Box', self::LINKS, '');

		self::assertSame(
			[
				"box.latte:1 orisai.nette.link.possiblySignalNotFound Link destination 'save!' names signal 'save', but Box"
					. ' has no public method handleSave().',
				'box.latte:2 ' . self::missing('Box'),
				'box.latte:2 ' . self::missing('Panel'),
			],
			$this->analyse(),
		);
	}

	public function testAPartialOfAPresenter(): void
	{
		$this->presenter('HomePresenter', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', self::LINKS . "<a href=\"{plink nope!}\">c</a>\n");

		self::assertSame(
			['_part.latte:2 ' . self::missing('HomePresenter'), '_part.latte:3 ' . self::missing('HomePresenter')],
			$this->analyse(),
		);
	}

	public function testNestedIncludes(): void
	{
		$this->control('Panel', "{include '_outer.latte'}\n");
		$this->project->write('src/_outer.latte', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', self::LINKS . "{include '_outer.latte'}\n");

		self::assertContains('_part.latte:2 ' . self::missing('Panel'), $this->analyse());
	}

	public function testIncludesInABlockAndInADefine(): void
	{
		$this->control(
			'Panel',
			"{block a}{include '_block.latte'}{/block}\n{define b}{include '_define.latte'}{/define}\n{include b}\n",
		);
		$this->project->write('src/_block.latte', self::LINKS);
		$this->project->write('src/_define.latte', self::LINKS);

		self::assertSame(
			['_block.latte:2 ' . self::missing('Panel'), '_define.latte:2 ' . self::missing('Panel')],
			$this->analyse(),
		);
	}

	public function testEveryConstructLinksThroughTheRenderer(): void
	{
		$this->control(
			'Panel',
			"{layout '_layout.latte'}\n{import '_import.latte'}\n{block a}\n{sandbox '_sandbox.latte'}\n"
				. "{embed '_embed.latte'}{/embed}\n{include b from '_from.latte'}\n{include '_with.latte' with blocks}\n{/block}\n",
		);
		$this->project->write('src/_layout.latte', "{link nope!}\n{include a}\n");
		$this->project->write('src/_import.latte', "{define c}{link nope!}{/define}\n");
		$this->project->write('src/_from.latte', "{define b}{link nope!}{/define}\n");
		foreach (['_sandbox', '_embed', '_with'] as $name) {
			$this->project->write('src/' . $name . '.latte', "{link nope!}\n");
		}

		$expected = [];
		foreach (['_embed', '_from', '_import', '_layout', '_sandbox', '_with'] as $name) {
			$expected[] = $name . '.latte:1 ' . self::missing('Panel');
		}

		self::assertSame([...$expected, ...DisabledSandbox::findingAt('panel.latte:4')], $this->analyse());
	}

	public function testAPartialReachedFromATemplateNoRendererIsKnownFor(): void
	{
		$this->project->write('src/page.latte', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', "<a href=\"{link nope!}\">b</a>\n<a href=\"{link this}\">c</a>\n");

		self::assertSame(
			[
				"_part.latte:1 orisai.nette.link.linkingClassOpaque Link destination 'nope!' is made by the control rendering"
					. ' the template, which is not known: the link is not checked.',
			],
			$this->analyse(),
		);
		self::assertStringContainsString(
			"No renderer is known of 'src/page.latte', through which the template is reached.",
			(string) $this->project->tipOf(
				$this->project->path('src/_part.latte'),
				1,
				"Link destination 'nope!' is made by the control rendering the template, which is not known: the link is not"
					. ' checked.',
			),
		);
	}

	public function testTheFactoryVariablesCross(): void
	{
		$this->presenter('HomePresenter', "{include '_part.latte'}\n");
		$this->project->write(
			'src/_part.latte',
			"{do PHPStan\\dumpType(\$control)}\n{do PHPStan\\dumpType(\$presenter)}\n{do PHPStan\\dumpType(\$flashes)}\n",
		);

		self::assertSame(
			[
				'_part.latte:1 phpstan.dumpType Dumped type: HomePresenter',
				'_part.latte:2 phpstan.dumpType Dumped type: HomePresenter',
				'_part.latte:3 phpstan.dumpType Dumped type: array<stdClass>',
			],
			$this->analyse(),
		);
	}

	public function testTheRenderersOfSeveralWaysAreTypedAsTheirCommonClass(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n");
		$this->control('Box', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', "{do PHPStan\\dumpType(\$control)}\n");

		self::assertSame(
			['_part.latte:1 phpstan.dumpType Dumped type: Nette\Application\UI\Control'],
			$this->analyse(),
		);
	}

	public function testAConstructNotHandingTheVariablesOn(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n{sandbox '_part.latte'}\n{sandbox '_boxed.latte'}\n");
		$this->project->write('src/_part.latte', "{\$control->getName()}\n");
		$this->project->write('src/_boxed.latte', "{\$control->getName()}\n");

		self::assertSame(
			[
				'_boxed.latte:1 variable.undefined Undefined variable: $control',
				'_part.latte:1 variable.undefined Variable $control might not be defined. | The {sandbox} in \'src/panel.latte\' does'
					. ' not pass it, while the {include} in \'src/panel.latte\' does.',
				...DisabledSandbox::findingAt('panel.latte:2'),
				"panel.latte:2 orisai.nette.latte.includeMissingVariable Include target 'src/_part.latte' requires variable"
					. " \$control that is not provided. | 'src/_part.latte' reads it without checking that it exists.",
				...DisabledSandbox::findingAt('panel.latte:3'),
			],
			$this->analyse(),
		);
	}

	public function testComponentsOfTheRenderer(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n{include '_other.latte', control: \$control}\n");
		$this->project->write(
			'src/_part.latte',
			"{control menu}\n{control gone}\n{do PHPStan\\dumpType(\$control['menu'])}\n{\$control['gone']->getName()}\n",
		);
		$this->project->write('src/_other.latte', "{do PHPStan\\dumpType(\$control['menu'])}\n");

		self::assertSame(
			[
				'_other.latte:1 phpstan.dumpType Dumped type: Menu',
				'_part.latte:2 orisai.nette.component.noSuchComponent Component \'gone\' does not exist on Panel.',
				'_part.latte:3 phpstan.dumpType Dumped type: Menu',
				'_part.latte:4 orisai.nette.component.noSuchComponent Component \'gone\' does not exist on Panel.',
			],
			$this->analyse(),
		);
	}

	public function testAControlTagReadsTheRendererWhereTheVariablesDoNotCross(): void
	{
		$this->control('Panel', "{sandbox '_part.latte'}\n");
		$this->control('Box', "{sandbox '_part.latte'}\n");
		$this->project->write('src/_part.latte', "{control menu}\n{control gone}\n");

		self::assertSame(
			[
				'_part.latte:2 orisai.nette.component.noSuchComponent Component \'gone\' does not exist on'
					. ' Nette\Application\UI\Control.',
				...DisabledSandbox::findingAt('box.latte:1'),
				...DisabledSandbox::findingAt('panel.latte:1'),
			],
			$this->analyse(),
		);
	}

	public function testAVariableHandedOnUnderTheNameOfTheControlIsNotTheRenderer(): void
	{
		$this->control(
			'Panel',
			"{var \$other = new Menu}\n{include '_part.latte', control: \$other}\n{include '_part.latte'}\n",
		);
		$this->project->write('src/_part.latte', "{\$control['gone']}\n{link nope!}\n{control gone}\n");

		self::assertSame(
			[
				'_part.latte:2 ' . self::missing('Panel'),
				'_part.latte:3 orisai.nette.component.noSuchComponent Component \'gone\' does not exist on Panel.',
			],
			$this->analyse(),
		);
	}

	public function testAPartialOfARendererAndOfATemplateNoRendererIsKnownFor(): void
	{
		$this->control('Panel', "{include '_part.latte'}\n");
		// A renderer naming its template by its class: another template beside it is not certainly rendered by nothing.
		$this->project->write('src/BaseWidget.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class BaseWidget extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->getTemplate()->setFile($this->templatePath());
		$this->getTemplate()->render();
	}

	protected function templatePath(): string
	{
		$reflector = new \ReflectionClass($this);

		return dirname((string) $reflector->getFileName()) . '/' . lcfirst($reflector->getShortName()) . '.latte';
	}

}

PHP);
		$this->project->write(
			'src/Widget.php',
			"<?php declare(strict_types = 1);\n\nfinal class Widget extends BaseWidget\n{\n\n}\n",
		);
		$this->project->write('src/widget.latte', "text\n");
		$this->project->write('src/page.latte', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', "{link nope!}\n{link this}\n{plink nope!}\n");

		self::assertSame(
			[
				"_part.latte:1 orisai.nette.link.linkingClassOpaque Link destination 'nope!' is made by the control rendering"
					. ' the template, which is not known: the link is not checked.',
				'_part.latte:1 ' . self::missing('Panel'),
				"_part.latte:3 orisai.nette.link.presenterOpaque Link destination 'nope!' depends on the presenter rendering"
					. ' the template, which is not known: the link is not checked.',
			],
			$this->analyse(['discovery' => ['formulas' => ['BaseWidget' => 'dirname-lcfirst']]]),
		);
	}

	public function testAFormOfTheRenderer(): void
	{
		$factory = "\tprotected function createComponentForm(): Nette\\Application\\UI\\Form\n\t{\n"
			. "\t\t\$form = new Nette\\Application\\UI\\Form();\n\t\t\$form->addText('name');\n\n\t\treturn \$form;\n\t}\n";
		$this->control('Panel', "{form form}{input gone}{/form}\n{include '_part.latte'}\n", $factory);
		$this->project->write('src/_part.latte', "{form form}{input gone}{/form}\n");

		$files = [];
		foreach ($this->analyse() as $finding) {
			$files[] = explode(' ', $finding)[0];
		}

		self::assertSame(['_part.latte:1', 'panel.latte:1'], $files);
	}

	public function testATemplateRenderedWithoutAControlProvidesNoneToItsPartials(): void
	{
		$this->project->write('src/Mail.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mail extends Nette\Application\UI\Control
{

	private Nette\Bridges\ApplicationLatte\TemplateFactory $factory;

	public function __construct(Nette\Bridges\ApplicationLatte\TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/mail.latte');
		$this->getTemplate()->render();
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		return $this->factory->createTemplate();
	}

}

PHP);
		$this->project->write('src/mail.latte', "{include '_part.latte'}\n");
		$this->project->write('src/_part.latte', "{snippet s}x{/snippet}\n{control menu}\n");

		$tip = ' | It is only available when createTemplate() receives a control, but every renderer linked to this template'
			. ' creates it standalone (no control argument), so this macro fatals at runtime.';
		self::assertSame(
			[
				'_part.latte:1 orisai.nette.latte.providerUnavailable {snippet}/{snippetArea} needs the snippetDriver'
					. ' provider, which is undefined here.' . $tip,
				'_part.latte:2 orisai.nette.latte.providerUnavailable {control} needs the uiControl provider, which is'
					. ' undefined here.' . $tip,
			],
			$this->analyse(),
		);
	}

	private static function missing(string $class): string
	{
		return "orisai.nette.link.signalNotFound Link destination 'nope!' names signal 'nope', but $class has no public"
			. ' method handleNope().';
	}

	private function control(
		string $class,
		string $template,
		string $members = "\tpublic function handleSave(): void\n\t{\n\t}\n"
	): void
	{
		$file = lcfirst($class) . '.latte';
		$this->project->write('src/' . $file, $template);
		$this->project->write('src/Menu.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Menu extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write("src/$class.php", <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\\Application\\UI\\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\\Bridges\\ApplicationLatte\\DefaultTemplate::class;
	}

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/$file');
		\$template->render();
	}

	protected function createComponentMenu(): Menu
	{
		return new Menu();
	}

$members
}

PHP);
	}

	private function presenter(string $class, string $template): void
	{
		$this->project->write('src/page.latte', $template);
		$this->project->write("src/$class.php", <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\\Application\\UI\\Presenter
{

	public function formatTemplateClass(): string
	{
		return Nette\\Bridges\\ApplicationLatte\\DefaultTemplate::class;
	}

	public function renderDefault(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/page.latte');
	}

	public function handleSave(): void
	{
	}

}

PHP);
	}

	/**
	 * @param array<string, mixed> $latte
	 * @return list<string>
	 */
	private function analyse(array $latte = []): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'ignoreErrors' => [
					['identifiers' => ['return.unusedType', 'orisai.nette.latte.orphanTemplate', 'orisai.nette.latte.includeCycle']],
					['identifier' => 'missingType.generics', 'reportUnmatched' => false],
					['identifier' => 'shipmonk.deadMethod', 'reportUnmatched' => false],
				],
				'reportUnmatchedIgnoredErrors' => false,
				'bootstrapFiles' => [dirname(__DIR__, 2) . '/autoload.php', $this->project->path('autoload.php')],
				'projectType' => 'closed',
				'orisai' => ['nette' => ['latte' => ['enabled' => true] + $latte]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier'] . ' '
				. str_replace("\n", ' ', $message['message']);
		}

		sort($findings);

		return $findings;
	}

}
