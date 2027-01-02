<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DisabledSandbox;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function explode;
use function lcfirst;
use function sort;
use function str_replace;
use function strncmp;
use function ucfirst;

/**
 * Form tags of a template another one renders are judged by the forms of the classes rendering that one: the form a
 * tag names, and the form open where the template or the block is rendered.
 */
final class FormsAcrossIncludesSpawnTest extends BaseTestCase
{

	private const ALSO_UNKNOWN = 'These tags outside a {form} may be rendered in a form that is not known as well: their'
		. ' names are not checked against it.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('forms-across-includes');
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

	/**
	 * @param array<string, string> $templates the control's `panel.latte` and what it reaches
	 * @param list<string> $expected
	 *
	 * @dataProvider provideTemplates
	 */
	public function testTheTagsAreJudgedByTheFormTheyAreRenderedIn(array $templates, array $expected): void
	{
		$this->control('Panel', self::forms());
		$this->templates($templates);

		self::assertSame($expected, $this->analyse());
	}

	/**
	 * @return Generator<string, array{array<string, string>, list<string>}>
	 */
	public function provideTemplates(): Generator
	{
		yield 'a form the partial opens' => [
			['panel' => "{include '_part.latte'}", '_part' => '{form edit}{input name}{input gone}{/form}'],
			['_part:1 ' . self::unknown('gone', 'edit')],
		];

		yield 'a form opened around the include' => [
			[
				'panel' => "{form edit}{include '_part.latte'}{/form}",
				'_part' => "{input name}{input gone1}\n<input n:name=\"gone2\">\n{label gone3 /}\n{inputError gone4}\n"
					. "{formContainer address}{input street}{input gone5}{/formContainer}\n{input address}\n"
					. '{formContainer name}{/formContainer}',
			],
			[
				'_part:1 ' . self::unknown('gone1', 'edit'),
				'_part:2 ' . self::unknown('gone2', 'edit'),
				'_part:3 ' . self::unknown('gone3', 'edit'),
				'_part:4 ' . self::unknown('gone4', 'edit'),
				'_part:5 ' . self::unknown('address.gone5', 'edit'),
				"_part:6 containerAsControl Component 'address' on form 'edit' is a container, not a control (Panel).",
				"_part:7 controlAsContainer Component 'name' on form 'edit' is a control, not a container (Panel).",
			],
		];

		yield 'containers opened around the include' => [
			[
				'panel' => "{form edit}{formContainer address}{include '_part.latte'}{/formContainer}{/form}",
				'_part' => '{input street}{input name}',
			],
			['_part:1 ' . self::unknown('address.name', 'edit')],
		];

		yield 'a container no form of the renderer has, reported by its own tag' => [
			[
				'panel' => "{form other}{formContainer address}{include '_part.latte'}{/formContainer}{/form}",
				'_part' => '{input street}',
			],
			['panel:1 ' . self::unknown('address', 'other')],
		];

		yield 'an include in two forms' => [
			[
				'panel' => "{form edit}{include '_part.latte'}{/form}{form other}{include '_part.latte'}{/form}",
				'_part' => "{input gone}\n{input title}\n{input name}\n{input address}\n{formContainer title}{/formContainer}",
			],
			[
				'_part:1 ' . self::unknown('gone', 'edit'),
				'_part:1 ' . self::unknown('gone', 'other'),
				'_part:2 ' . self::possibly('title', 'other', "It exists on form 'edit' (Panel)."),
				"_part:4 containerAsControl Component 'address' on form 'edit' is a container, not a control (Panel).",
				'_part:4 ' . self::unknown('address', 'other'),
				"_part:5 controlAsContainer Component 'title' on form 'edit' is a control, not a container (Panel).",
				'_part:5 ' . self::unknown('title', 'other'),
			],
		];

		yield 'nested includes and a cycle of them' => [
			[
				'panel' => "{form edit}{include '_outer.latte'}{/form}",
				'_outer' => "{include '_part.latte'}",
				'_part' => "{input gone}{include '_outer.latte'}",
			],
			['_part:1 ' . self::unknown('gone', 'edit')],
		];

		yield 'a sandbox' => [
			['panel' => "{form edit}{sandbox '_part.latte'}{/form}", '_part' => '{input gone}'],
			[
				'_part:1 ' . self::unknown('gone', 'edit'),
				...DisabledSandbox::findingAt('panel:1', ' | ' . DisabledSandbox::TIP),
			],
		];

		yield 'an embed and its block' => [
			[
				'panel' => "{form edit}{embed '_part.latte'}{block a}{input gone1}{/block}{/embed}{/form}",
				'_part' => '{input gone2}{block a}{/block}',
			],
			['_part:1 ' . self::unknown('gone2', 'edit'), 'panel:1 ' . self::unknown('gone1', 'edit')],
		];

		yield 'blocks of an import' => [
			[
				'panel' => "{import '_part.latte'}{form edit}{include a}{/form}",
				'_part' => "{define a}{input gone}{/define}\n{define uncalled}{input gone}{/define}",
			],
			[
				'_part:1 ' . self::unknown('gone', 'edit'),
				'_part:2 ' . self::opaque('No tag is known to render the block, or the template, in _part.latte.'),
			],
		];

		yield 'a block of a file' => [
			[
				'panel' => "{form edit}{include a from '_part.latte'}{/form}",
				'_part' => "{define a}{input gone}{/define}\n{input body}",
			],
			[
				'_part:1 ' . self::unknown('gone', 'edit'),
				'_part:2 ' . self::opaque('No tag is known to render the block, or the template, in _part.latte.'),
			],
		];

		yield 'a layout' => [
			[
				'panel' => "{layout '_layout.latte'}{block content}{form edit}{input gone1}{/form}{/block}",
				'_layout' => '{form edit}{input gone2}{/form}{include content}',
			],
			['_layout:1 ' . self::unknown('gone2', 'edit'), 'panel:1 ' . self::unknown('gone1', 'edit')],
		];

		yield 'a block the layout calls in its form' => [
			[
				'panel' => "{layout '_layout.latte'}{block content}{input gone}{/block}",
				'_layout' => '{form edit}{include content}{/form}',
			],
			['panel:1 ' . self::unknown('gone', 'edit')],
		];

		yield 'a block replacing one in the form of the layout of the layout' => [
			[
				'panel' => "{layout '_inner.latte'}{block content}{input gone}{/block}",
				'_inner' => "{layout '_layout.latte'}",
				'_layout' => '{form edit}{block content}{/block}{/form}',
			],
			['panel:1 ' . self::unknown('gone', 'edit')],
		];

		yield 'the body of the layout, rendered with no form open' => [
			['panel' => "{layout '_layout.latte'}{block a}{/block}", '_layout' => '{input gone}{include a}'],
			['_layout:1 ' . self::opaque('panel.latte is rendered with no form open.')],
		];

		yield 'a define called in another form than it is written in' => [
			['panel' => "{form edit}{define a}{input title}{/define}{/form}\n{form other}{include a}{/form}"],
			['panel:1 ' . self::unknown('title', 'other')],
		];

		yield 'a define nothing calls, judged where it is written' => [
			['panel' => '{form edit}{define a}{input title}{input gone}{/define}{/form}'],
			['panel:1 ' . self::unknown('gone', 'edit')],
		];

		yield 'a block outside a form, called in one' => [
			['panel' => "{block a}{input gone}{/block}\n{form edit}{include a}{/form}"],
			[
				'panel:1 ' . self::opaque('panel.latte is rendered with no form open.', self::ALSO_UNKNOWN),
				'panel:1 ' . self::unknown('gone', 'edit'),
			],
		];

		yield 'an existence check around the include or in the partial' => [
			[
				'panel' => "{form edit}{ifset \$form['zip']}{include '_part.latte', form: \$form}{/ifset}"
					. "{formContainer address}{include '_inner.latte', form: \$form}{/formContainer}{/form}",
				'_part' => "{input zip}{ifset \$form['zap']}{input zap}{/ifset}",
				'_inner' => "<input n:name=\"zip\" n:ifset=\"\$form['address']['zip']\">",
			],
			[
				"panel:1 constantExistenceCheck Form component 'zip' in isset() never exists."
					. ' | The form declares no createComponentZip(), so the check cannot build one either.',
			],
		];

		yield 'an existence check around one of two includes' => [
			[
				'panel' => "{form edit}{include '_part.latte'}{ifset \$form['zip']}{include '_part.latte'}{/ifset}{/form}",
				'_part' => '{input zip}',
			],
			[
				'_part:1 ' . self::unknown('zip', 'edit'),
				"panel:1 constantExistenceCheck Form component 'zip' in isset() never exists."
					. ' | The form declares no createComponentZip(), so the check cannot build one either.',
			],
		];

		yield 'an include no form is open at' => [
			['panel' => "{form edit}{/form}{include '_part.latte'}", '_part' => "\n{input name}\n{input gone}"],
			['_part:2 ' . self::opaque('panel.latte is rendered with no form open.')],
		];

		yield 'blocks and a define written as attributes' => [
			[
				'panel' => "<div n:block=\"a\">{input gone1}</div>\n<div n:inner-block=\"b\">{input gone2}</div>\n"
					. "<div n:define=\"c\">{input gone3}</div>\n{form edit}{include a}{include b}{include c}{/form}",
			],
			[
				'panel:1 ' . self::opaque('panel.latte is rendered with no form open.', self::ALSO_UNKNOWN),
				'panel:1 ' . self::unknown('gone1', 'edit'),
				'panel:2 ' . self::opaque('panel.latte is rendered with no form open.', self::ALSO_UNKNOWN),
				'panel:2 ' . self::unknown('gone2', 'edit'),
				'panel:3 ' . self::unknown('gone3', 'edit'),
			],
		];

		if (InstalledVersionsGuard::latteMajor() === 3) {
			yield 'a name of an expression under a check' => [
				[
					'panel' => "{form edit}{include '_part.latte', form: \$form}{/form}",
					'_part' => "{ifset \$form['name']}{input 1 + 1}{/ifset}",
				],
				[],
			];

			yield 'a check of the content of an element' => [
				['panel' => "{form edit}<div n:name=\"gone\" n:inner-ifset=\"\$form['gone']\">a</div>{/form}"],
				['panel:1 ' . self::unknown('gone', 'edit')],
			];

			yield 'a container of an expression around the include' => [
				[
					'panel' => "{form edit}{formContainer 1 + 1}{include '_part.latte'}{block a}{input gone}{/block}{/formContainer}"
						. '{/form}',
					'_part' => '{input gone}',
				],
				['_part:1 ' . self::opaque('The form or a container open in panel.latte is not named by a constant.')],
			];
		}

		yield 'a container named by a value around the include' => [
			[
				'panel' => "{varType string \$name}\n{form edit}{formContainer \$name}{include '_part.latte'}{/formContainer}{/form}",
				'_part' => "\n{input gone}{input \$name}{input address, a => 1}",
			],
			[
				'_part:2 formOpaque The form container is not named by a constant: the names in it are not checked.'
					. ' | Name the container by a constant, or a row of a replicator by its key, to check them.',
			],
		];

		yield 'a define called by an expression' => [
			['panel' => "{varType string \$x}{form edit}{include block (\$x)}{/form}\n{define field}{input name}{input address}{/define}"],
			[
				'panel:1 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'panel:2 method.notFound Call to an undefined method Nette\Forms\Container::getControl().',
				"panel:2 possiblyContainerAsControl Component 'address' on form 'edit' may be a container, not a control (Panel)."
					. ' | The block is rendered by a tag whose target is not a constant.',
			],
		];

		$missing = "noSuchComponent Component 'nope' does not exist on Panel."
			. ' | No renderer of the template holds it, and none declares its factory.';

		yield 'a component the renderer does not hold' => [
			['panel' => "{form nope}{input name}{/form}\n{form nope}{/form}"],
			["panel:1 $missing", "panel:2 $missing"],
		];

		yield 'a form named by a value' => [
			['panel' => "{form \$control['edit']}{include '_part.latte'}{input gone}{/form}", '_part' => '{input gone}'],
			[
				"_part:1 noSuchComponent Control 'gone' does not exist on form '\$control['edit']' (Nette\Application\UI\Form).",
				"panel:1 noSuchComponent Control 'gone' does not exist on form '\$control['edit']' (Nette\Application\UI\Form).",
			],
		];

		yield 'a form named by a value of no known form' => [
			[
				'panel' => "{varType Nette\Application\UI\Form \$given}\n{form \$given}{include '_part.latte'}{input gone}{/form}",
				'_part' => '{input gone}',
			],
			[
				'_part:1 ' . self::opaque('The form or a container open in panel.latte is not named by a constant.'),
				'panel:2 formOpaque The form is not named by a constant: the names in it are not checked.'
					. ' | Name the form by a constant to check them.',
			],
		];
	}

	public function testAComponentFittingTheTagInOneFormOnly(): void
	{
		$this->control(
			'Panel',
			self::form('edit', ['addContainer(\'address\')->addText(\'street\')', 'addText(\'name\')'])
				. self::form('other', ['addText(\'address\')', 'addText(\'name\')']),
		);
		$this->templates([
			'panel' => "{form edit}{include '_part.latte'}{/form}{form other}{include '_part.latte'}{/form}",
			'_part' => '{input address}',
		]);

		self::assertSame(
			[
				"_part:1 possiblyContainerAsControl Component 'address' on form 'edit' may be a container, not a control (Panel)."
					. " | It exists on form 'other' (Panel).",
			],
			$this->analyse(),
		);
	}

	public function testARendererEachIncludesThePartialIn(): void
	{
		$this->control('Panel', self::forms());
		$this->control('Box', self::form('edit', ['addText(\'name\')', 'addText(\'gone\')']));
		$this->templates([
			'panel' => "{form edit}{include '_part.latte'}{/form}\n{include '_opens.latte'}",
			'box' => "{form edit}{include '_part.latte'}{/form}\n{include '_opens.latte'}",
			'_part' => "{input name}{input gone}\n{input title}\n{input nowhere}",
			'_opens' => "{form edit}{input name}{input gone}{input nowhere}{/form}\n{form other}{input gone}{/form}",
		]);

		self::assertSame(
			[
				"_opens:1 noSuchComponent Control 'nowhere' does not exist on form 'edit' (Box, Panel).",
				"_opens:1 possiblyNoSuchComponent Control 'gone' may not exist on form 'edit' (Box, Panel)."
					. ' | It exists on the form of Box. It is missing on the form of Panel.',
				"_opens:2 possiblyNoSuchComponent Component 'other' may not exist on Nette\Application\UI\Control."
					. ' | 1 of the 2 renderers of the template holds it; it is missing on Box. The names in the form are checked'
					. " only on the renderers holding it. Check {ifset \$control['other']} before reading it.",
				"_opens:2 possiblyNoSuchComponent Control 'gone' may not exist on form 'other' (Box, Panel)."
					. ' | It is missing on the form of Panel. The form of Box is not resolved.',
				"_part:1 possiblyNoSuchComponent Control 'gone' may not exist on form 'edit' (Box, Panel)."
					. ' | It exists on the form of Box. It is missing on the form of Panel.',
				"_part:2 possiblyNoSuchComponent Control 'title' may not exist on form 'edit' (Box, Panel)."
					. ' | It exists on the form of Panel. It is missing on the form of Box.',
				"_part:3 noSuchComponent Control 'nowhere' does not exist on form 'edit' (Box, Panel).",
			],
			$this->analyse(),
		);
	}

	public function testATemplateNoRendererIsKnownForKeepsTheFindingsOfTheKnownOnes(): void
	{
		$this->control('Panel', self::forms());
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
		$this->templates([
			'widget' => 'text',
			'panel' => "{form edit}{include '_part.latte'}{/form}{include '_opens.latte'}",
			'page' => "{form edit}{include '_part.latte'}{/form}{include '_opens.latte'}{include '_free.latte'}",
			'_part' => '{input gone}',
			'_opens' => '{form edit}{input gone}{/form}',
			'_free' => '{input gone}',
		]);

		self::assertSame(
			[
				'_free:1 ' . self::opaque('No class is known to render page.latte.'),
				"_opens:1 formOpaque Form 'edit' may be of a renderer that is not known as well: the names in it are not checked"
					. ' against that one. | No class is known to render page.latte.',
				'_opens:1 ' . self::unknown('gone', 'edit'),
				'_part:1 ' . self::opaque('No class is known to render page.latte.', self::ALSO_UNKNOWN),
				'_part:1 ' . self::unknown('gone', 'edit'),
				'page:1 orisai.nette.latte.providerPossiblyUnavailable {form} needs the uiControl provider, which might be'
					. ' undefined here. | It is only available when createTemplate() receives a control, but no renderer of this'
					. ' template is known (no include, layout or renderer reaches the template), so this macro may fatal at'
					. ' runtime.',
			],
			$this->analyse(['discovery' => ['formulas' => ['BaseWidget' => 'dirname-lcfirst']]]),
		);
	}

	public function testARendererMakingItsTemplateForAnotherControl(): void
	{
		$this->control('Panel', self::forms());
		$this->control('Box', self::form('edit', ['addText(\'gone\')']) . <<<'PHP'

	private Panel $panel;

	private Nette\Bridges\ApplicationLatte\TemplateFactory $factory;

	public function __construct(Panel $panel, Nette\Bridges\ApplicationLatte\TemplateFactory $factory)
	{
		$this->panel = $panel;
		$this->factory = $factory;
	}

	protected function createTemplate(?string $class = null): Nette\Application\UI\Template
	{
		return $this->factory->createTemplate($this->panel);
	}

PHP);
		$this->templates([
			'panel' => "{include '_part.latte'}",
			'box' => "{include '_part.latte'}",
			'_part' => '{form edit}{input gone}{/form}',
		]);

		self::assertSame(
			[
				"_part:1 possiblyNoSuchComponent Control 'gone' may not exist on form 'edit' (Box, Panel)."
					. ' | It is missing on the form of Panel. The form of Box is not resolved.',
			],
			$this->analyse(),
		);
	}

	public function testATemplateOutsideTheAnalysedPathsHandsTheFormOn(): void
	{
		$this->control('Panel', self::forms());
		$this->project->write('lib/frame.latte', "{form edit}{include '../src/_part.latte'}{/form}\n");
		$this->templates(['panel' => "{include '../lib/frame.latte'}", '_part' => '{input gone}']);

		self::assertSame(['_part:1 ' . self::unknown('gone', 'edit')], $this->analyse());
	}

	public function testAScopeOutsideAFormIsAContainerOfTheFormOpenThere(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.3')) {
			self::markTestSkipped('{form scope} exists since nette/forms 3.3.');
		}

		$this->control('Panel', self::forms());
		$this->templates([
			'panel' => "{varType string \$name}{form edit}{include '_part.latte'}{/form}\n{form scope edit}{input gone1}{/form}\n"
				. "{block a}{form scope other}{input gone2}{/form}{/block}\n"
				. '{form edit}{include "$name"}{define field}{form scope address}{input gone3}{/form}{/define}{/form}',
			'_part' => '{form scope address}{input street}{input name}{/form}',
		]);

		self::assertSame(
			[
				'_part:1 ' . self::unknown('address.name', 'edit'),
				'panel:2 ' . self::unknown('gone1', 'edit'),
				'panel:3 ' . self::unknown('gone2', 'other'),
				'panel:4 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				"panel:4 possiblyNoSuchComponent Control 'address.gone3' may not exist on form 'edit' (Panel)."
					. ' | The block is rendered by a tag whose target is not a constant.',
			],
			$this->analyse(),
		);
	}

	public function testATypeOfAControlCrosses(): void
	{
		$this->control('Panel', self::form('edit', ['addText(\'name\')', 'addCheckbox(\'agree\')']));
		$this->templates([
			'panel' => "{form edit}{include '_part.latte'}{/form}",
			'_part' => '{input agree:x}',
		]);

		self::assertSame(
			[
				'_part:1 arguments.count Method Nette\Forms\Controls\Checkbox::getControlPart() invoked with 1 parameter, 0'
					. ' required.',
			],
			$this->analyse(),
		);
	}

	public function testAChangeOfTheIncluderOrOfTheFormReachesThePartialOnAWarmRun(): void
	{
		$this->control('Panel', self::forms());
		$this->templates(['panel' => "{form edit}{include '_part.latte'}{/form}", '_part' => '{input title}']);
		self::assertSame([], $this->analyse());

		$this->templates(['panel' => "{form other}{include '_part.latte'}{/form}"]);
		self::assertSame(['_part:1 ' . self::unknown('title', 'other')], $this->analyse());

		$this->control(
			'Panel',
			self::form('edit', ['addText(\'name\')']) . self::form('other', ['addText(\'title\')']),
		);
		self::assertSame([], $this->analyse());

		$this->templates(['panel' => "{include '_part.latte'}"]);
		self::assertSame(
			['_part:1 ' . self::opaque('panel.latte is rendered with no form open.')],
			$this->analyse(),
		);
	}

	/** A template rendering any control handed to it: no name it reads off the control is a certain finding. */
	public function testARendererOfAnyForm(): void
	{
		$this->control('Panel', self::forms());
		$this->templates(['panel' => <<<'LATTE'
{form edit}
	{foreach $form->getComponents() as $name => $component}
		{if $component instanceof Nette\Forms\Container}
			{formContainer $name}
				{foreach $component->getControls() as $inner}{input $inner}{/foreach}
				{input literal}
			{/formContainer}
			{formContainer $component}{input literal}{/formContainer}
		{elseif $component instanceof Nette\Forms\Controls\BaseControl}
			{var $type = $component->getOption('type') === 'text' ? 'text' : 'other'}
			{include "field-$type", $component}
			{label $component /}{input $component}{inputError $component}
			{input $name}{input "$name"}
		{/if}
	{/foreach}
	{input gone}
{/form}

{define field-text, Nette\Forms\Controls\BaseControl $input}
	<label n:name="$input">{$input->getCaption()}</label><input n:name="$input">{input name}{input gone}
	{include hint, $input}
{/define}

{define field-other, Nette\Forms\Controls\BaseControl $input}{input $input}{/define}

{define hint, Nette\Forms\Controls\BaseControl $input}
	{if $input->getOption('hint') !== null}<i n:foreach="$input->getErrors() as $error">{$error}</i>{/if}
{/define}
LATTE]);

		$unjudged = 'formOpaque The form container is not named by a constant: the names in it are not checked.'
			. ' | Name the container by a constant, or a row of a replicator by its key, to check them.';
		self::assertSame(
			[
				'panel:11 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'panel:16 ' . self::unknown('gone', 'edit'),
				'panel:20 ' . self::possibly(
					'gone',
					'edit',
					'The block is rendered by a tag whose target is not a constant.',
				),
				'panel:4 ' . $unjudged,
				'panel:8 ' . $unjudged,
			],
			$this->analyse(),
		);
	}

	private static function unknown(string $path, string $form): string
	{
		return "noSuchComponent Control '$path' does not exist on form '$form' (Panel).";
	}

	private static function possibly(string $path, string $form, string $tip): string
	{
		return "possiblyNoSuchComponent Control '$path' may not exist on form '$form' (Panel). | $tip";
	}

	private static function opaque(
		string $tip,
		string $message = 'The form these tags outside a {form} are rendered in is not known: their names are not checked.'
	): string
	{
		return "formOpaque $message | $tip";
	}

	private static function forms(): string
	{
		return self::form(
			'edit',
			['addText(\'name\')', 'addText(\'title\')', 'addContainer(\'address\')->addText(\'street\')'],
		) . self::form('other', ['addText(\'name\')']);
	}

	/**
	 * @param list<string> $adds
	 */
	private static function form(string $name, array $adds): string
	{
		$lines = '';
		foreach ($adds as $add) {
			$lines .= "\t\t\$form->$add;\n";
		}

		return "\tprotected function createComponent" . ucfirst($name) . "(): Nette\\Application\\UI\\Form\n\t{\n"
			. "\t\t\$form = new Nette\\Application\\UI\\Form();\n$lines\n\t\treturn \$form;\n\t}\n\n";
	}

	/**
	 * @param array<string, string> $templates name without the extension => source
	 */
	private function templates(array $templates): void
	{
		foreach ($templates as $name => $source) {
			$this->project->write("src/$name.latte", $source . "\n");
		}
	}

	private function control(string $class, string $members): void
	{
		$file = lcfirst($class) . '.latte';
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

$members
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
					['identifier' => 'echo.nonString', 'reportUnmatched' => false],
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
			$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
			$findings[] = basename($message['file'], '.latte') . ':' . $message['line'] . ' '
				. str_replace(
					['orisai.nette.latteForms.', 'orisai.nette.component.'],
					'',
					(string) $message['identifier'],
				) . ' '
				. explode(' | ', str_replace("\n", ' ', $message['message']))[0]
				. ($tip === null || strncmp($tip, 'Generated by ', 13) === 0
					? ''
					: ' | ' . str_replace('src/', '', explode("\n", $tip)[0]));
		}

		sort($findings);

		return $findings;
	}

}
