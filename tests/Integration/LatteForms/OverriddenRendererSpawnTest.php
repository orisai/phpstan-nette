<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Application\UI\Control;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_values;
use function dirname;
use function natsort;
use function sprintf;
use function str_replace;
use function strpos;

/**
 * A template's read through an override of offsetGet(), of its renderer or of a form, is not checked unless the child
 * is held; `{control x}` and getComponent() do not run the override and stay judged.
 */
final class OverriddenRendererSpawnTest extends BaseTestCase
{

	private const RENDERING = <<<'PHP'

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentGrid(): Grid
	{
		return new Grid();
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('a');
		$form->addContainer('box')->addText('in');

		return $form;
	}

	protected function createComponentOwn(): OwnForm
	{
		$form = new OwnForm();
		$form->addText('a');

		return $form;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/' . self::class . '.latte');
		$template->render();
	}

PHP;

	private const TEMPLATE = <<<'LATTE'
{$control['nope']->getName()}
{if rand(0, 1) === 1}{$control->getComponent('nope')->getName()}{/if}
{control nope}
{$control['grid']->getName()}
{$control['grid']['nope']->getName()}
{$control['grid']['held']->getName()}
{$control->getComponent('grid')['nope']->getName()}
{form form}
{input a}
{input nope}
{input box}
{formContainer box}
{input in}
{input nope}
{/formContainer}
{$form['nope']->getName()}
{$form['a']->getName()}
{/form}
{form grid}{/form}
{form own}
{input a}
{input nope}
{$form['nope']->getName()}
{/form}
{ifset $control['nope']}{$control['nope']->getName()}{/ifset}
{var $local = $control['form']}
{$local['nope']->getName()}
{control grid}
LATTE;

	private const ADDED_ELSEWHERE = <<<'LATTE'
{$control['wired']->getName()}
{$control['grid']['wired']->getName()}
{form form}
{input wired}
{/form}
LATTE;

	private const EVERY_MACRO = <<<'LATTE'
{form form}
{input one}
{label two /}
{inputError three}
<input n:name="four">
{formContainer five}{/formContainer}
{input a}
{formContainer box}
{label six /}
<input n:name="seven">
{input in}
{/formContainer}
{/form}
LATTE;

	private const OVERRIDE = <<<'PHP'

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Grid();
	}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('overridden-renderer');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testGetComponentCannotBeOverridden(): void
	{
		self::assertTrue((new ReflectionMethod(Control::class, 'getComponent'))->isFinal());
		self::assertFalse((new ReflectionMethod(Control::class, 'offsetGet'))->isFinal());
	}

	/**
	 * @return iterable<string, array{string, string, list<string>}>
	 */
	public static function dataRenderers(): iterable
	{
		yield 'no override' => [
			'PlainWidget',
			'',
			[
				"1 orisai.nette.component.noSuchComponent Component 'nope' does not exist on PlainWidget.",
				"2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on PlainWidget.",
				"3 orisai.nette.component.noSuchComponent Component 'nope' does not exist on PlainWidget.",
				"5 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				"7 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				"10 orisai.nette.component.noSuchComponent Control 'nope' does not exist on form 'form' (PlainWidget).",
				"11 orisai.nette.latteForms.containerAsControl Component 'box' on form 'form' is a container, not a control (PlainWidget).",
				"14 orisai.nette.component.noSuchComponent Control 'box.nope' does not exist on form 'form' (PlainWidget).",
				"16 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
				"19 orisai.nette.latteForms.unknownForm Component 'grid' is not a form (PlainWidget).",
				self::through(22, 'nope', 'OwnForm', 'OwnForm'),
				self::through(23, 'nope', 'OwnForm', 'OwnForm'),
				"27 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			],
		];

		yield 'an override declaring a component' => [
			'WideWidget',
			self::OVERRIDE,
			[
				self::through(1, 'nope', 'WideWidget', 'WideWidget'),
				"2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on WideWidget.",
				"3 orisai.nette.component.noSuchComponent Component 'nope' does not exist on WideWidget.",
				self::given(5, 'nope', 'Grid', 'WideWidget'),
				"7 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				self::given(10, 'nope', 'Nette\\Application\\UI\\Form', 'WideWidget'),
				self::given(11, 'box', 'Nette\\Application\\UI\\Form', 'WideWidget'),
				self::given(14, 'nope', 'Nette\\Forms\\Container', 'WideWidget'),
				self::given(16, 'nope', 'Nette\\Application\\UI\\Form', 'WideWidget'),
				self::through(19, 'grid', 'WideWidget', 'WideWidget'),
				self::through(22, 'nope', 'OwnForm', 'OwnForm'),
				self::through(23, 'nope', 'OwnForm', 'OwnForm'),
				self::given(27, 'nope', 'Nette\\Application\\UI\\Form', 'WideWidget'),
			],
		];

		yield 'an override declaring a class' => [
			'DeclaringWidget',
			<<<'PHP'

	/** @param mixed $name */
	public function offsetGet($name): Grid
	{
		return new Grid();
	}

PHP,
			[
				self::through(1, 'nope', 'DeclaringWidget', 'DeclaringWidget'),
				"2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on DeclaringWidget.",
				"3 orisai.nette.component.noSuchComponent Component 'nope' does not exist on DeclaringWidget.",
				"5 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				"7 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				self::given(10, 'nope', 'Nette\\Application\\UI\\Form', 'DeclaringWidget'),
				self::given(11, 'box', 'Nette\\Application\\UI\\Form', 'DeclaringWidget'),
				self::given(14, 'nope', 'Nette\\Forms\\Container', 'DeclaringWidget'),
				self::given(16, 'nope', 'Nette\\Application\\UI\\Form', 'DeclaringWidget'),
				self::through(19, 'grid', 'DeclaringWidget', 'DeclaringWidget'),
				self::through(22, 'nope', 'OwnForm', 'OwnForm'),
				self::through(23, 'nope', 'OwnForm', 'OwnForm'),
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataRenderers
	 */
	public function testTheReadsOfATemplate(string $class, string $override, array $expected): void
	{
		self::assertSame($expected, $this->findings($class, $override, self::TEMPLATE, 'closed'));
	}

	public function testAChildTheConstructorMayAdd(): void
	{
		$constructor = <<<'PHP'

	public function __construct(string $name)
	{
		$this->addComponent(new Grid(), $name);
	}

PHP;
		$template = "{if rand(0, 1) === 1}{\$control['some']->getName()}{/if}\n{\$control['some']['below']->getName()}";

		$possible = "1 orisai.nette.component.possiblyNoSuchComponent Component 'some' may not exist on PlainWidget.";
		$below = str_replace('1 ', '2 ', $possible);
		self::assertSame([$possible, $below], $this->findings('PlainWidget', $constructor, $template, 'closed'));
		self::assertSame(
			[
				self::through(1, 'some', 'WideWidget', 'WideWidget'),
				$possible,
				self::through(2, 'some', 'WideWidget', 'WideWidget'),
				$below,
			],
			$this->findings('WideWidget', $constructor . self::OVERRIDE, $template, 'closed'),
		);
	}

	public function testOneOfTwoRenderersOverrides(): void
	{
		$rendering = str_replace("self::class . '.latte'", "'WideWidget.latte'", self::RENDERING);
		$this->write(
			'PlainWidget',
			"final class PlainWidget extends Nette\\Application\\UI\\Control\n{\n" . $rendering . "\n}",
		);

		self::assertSame(
			[
				self::through(1, 'nope', 'Nette\\Application\\UI\\Control', 'WideWidget'),
				self::given(2, 'nope', 'Grid', 'WideWidget'),
				self::given(5, 'nope', 'Nette\\Application\\UI\\Form', 'WideWidget'),
				self::through(7, 'grid', 'WideWidget', 'WideWidget'),
				"8 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Nette\\Application\\UI\\Control.",
			],
			$this->findings('WideWidget', self::OVERRIDE, <<<'LATTE'
{$control['nope']->getName()}
{$control['grid']['nope']->getName()}
{form form}
{input a}
{input nope}
{/form}
{form grid}{/form}
{control nope}
LATTE, 'closed'),
		);
	}

	public function testAFormOnOneOfTwoRenderersOnly(): void
	{
		$this->write(
			'GridlessWidget',
			"final class GridlessWidget extends Nette\\Application\\UI\\Control\n{\n" . str_replace(
				["self::class . '.latte'", "createComponentGrid(): Grid\n\t{\n\t\treturn new Grid();"],
				[
					"'WideWidget.latte'",
					"createComponentGrid(): Nette\\Application\\UI\\Form\n\t{\n\t\treturn new Nette\\Application\\UI\\Form();",
				],
				self::RENDERING,
			) . "\n}",
		);
		$template = "{form grid}\n{input nope}\n{/form}";

		$control = "2 orisai.nette.component.noSuchComponent Control 'nope' does not exist on form 'grid' (GridlessWidget).";
		self::assertSame(
			[
				"1 orisai.nette.latteForms.possiblyUnknownForm Component 'grid' may not be a form (GridlessWidget, WideWidget).",
				$control,
			],
			$this->findings('WideWidget', '', $template, 'closed'),
		);
		self::assertSame(
			[self::through(1, 'grid', 'WideWidget', 'WideWidget'), $control],
			$this->findings('WideWidget', self::OVERRIDE, $template, 'closed'),
		);
	}

	/**
	 * @return iterable<string, array{bool, string, list<string>}>
	 */
	public static function dataIncluded(): iterable
	{
		$reads = static fn (string $owner): array => [
			self::through(1, 'nope', $owner, 'WideWidget'),
			self::given(2, 'nope', 'Grid', 'WideWidget'),
			"4 orisai.nette.component.noSuchComponent Component 'nope' does not exist on $owner.",
			"5 orisai.nette.component.noSuchComponent Component 'nope' does not exist on $owner.",
		];

		yield 'by the template of an overriding renderer' => [false, self::OVERRIDE, $reads('WideWidget')];

		yield 'by the templates of two renderers, one overriding' => [
			true,
			self::OVERRIDE,
			$reads('Nette\\Application\\UI\\Control'),
		];

		yield 'by the template of a renderer without an override' => [
			false,
			'',
			[
				"1 orisai.nette.component.noSuchComponent Component 'nope' does not exist on WideWidget.",
				"2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				"4 orisai.nette.component.noSuchComponent Component 'nope' does not exist on WideWidget.",
				"5 orisai.nette.component.noSuchComponent Component 'nope' does not exist on WideWidget.",
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataIncluded
	 */
	public function testTheReadsOfAnIncludedTemplate(bool $second, string $override, array $expected): void
	{
		if ($second) {
			$this->write(
				'PlainWidget',
				"final class PlainWidget extends Nette\\Application\\UI\\Control\n{\n" . self::RENDERING . "\n}",
			);
			$this->project->write('src/PlainWidget.latte', "{include 'part.latte'}\n");
		}

		$this->project->write('src/part.latte', <<<'LATTE'
{$control['nope']->getName()}
{$control['grid']['nope']->getName()}
{$control['grid']['held']->getName()}
{$control->getComponent('nope')->getName()}
{control nope}

LATTE);

		self::assertSame($expected, $this->findings('WideWidget', $override, "{include 'part.latte'}", 'closed'));
	}

	/**
	 * @return iterable<string, array{string, string, bool, list<string>}>
	 */
	public static function dataFormOfAnIncluder(): iterable
	{
		$form = 'Nette\\Application\\UI\\Form';
		$tags = "{input a}\n{input nope}\n{input box}\n{formContainer box}{input in}\n{input nope}{/formContainer}\n";

		yield 'the form opened around the include' => [
			'{form form}{include \'part.latte\'}{/form}',
			$tags,
			false,
			[
				self::given(2, 'nope', $form, 'WideWidget'),
				self::given(3, 'box', $form, 'WideWidget'),
				self::given(5, 'nope', 'Nette\\Forms\\Container', 'WideWidget'),
			],
		];

		yield 'the form opened in the included template' => [
			'{include \'part.latte\'}',
			'{form form}' . $tags . "{/form}\n{form grid}{/form}\n{form own}{input nope}{/form}",
			false,
			[
				self::given(2, 'nope', $form, 'WideWidget'),
				self::given(3, 'box', $form, 'WideWidget'),
				self::given(5, 'nope', 'Nette\\Forms\\Container', 'WideWidget'),
				self::through(7, 'grid', 'WideWidget', 'WideWidget'),
				self::through(8, 'nope', 'OwnForm', 'OwnForm'),
			],
		];

		yield 'by two renderers, one overriding' => [
			'{form form}{include \'part.latte\'}{/form}',
			$tags,
			true,
			[
				self::given(2, 'nope', $form, 'WideWidget'),
				self::given(3, 'box', $form, 'WideWidget'),
				self::given(5, 'nope', 'Nette\\Forms\\Container', 'WideWidget'),
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataFormOfAnIncluder
	 */
	public function testTheFormTagsOfAnIncludedTemplate(
		string $template,
		string $part,
		bool $second,
		array $expected
	): void
	{
		if ($second) {
			$this->write(
				'PlainWidget',
				"final class PlainWidget extends Nette\\Application\\UI\\Control\n{\n" . self::RENDERING . "\n}",
			);
			$this->project->write('src/PlainWidget.latte', $template . "\n");
		}

		$this->project->write('src/part.latte', $part . "\n");

		self::assertSame($expected, $this->findings('WideWidget', self::OVERRIDE, $template, 'closed'));
	}

	public function testAnAddOfAnotherFileInAnIncludedTemplate(): void
	{
		$this->write('Wiring', <<<'PHP'
final class Wiring
{

	public function wire(WideWidget $widget): void
	{
		$widget->getComponent('form')->addText('wired');
	}

}
PHP);
		$this->project->write('src/part.latte', "{input wired}\n");

		self::assertSame(
			[self::given(1, 'wired', 'Nette\\Application\\UI\\Form', 'WideWidget')],
			$this->findings('WideWidget', self::OVERRIDE, "{form form}{include 'part.latte'}{/form}", 'open'),
		);
	}

	/**
	 * @return iterable<string, array{string, string, list<string>}>
	 */
	public static function dataExtended(): iterable
	{
		$form = 'Nette\\Application\\UI\\Form';
		$own = self::through(22, 'nope', 'OwnForm', 'OwnForm');

		yield 'of a renderer without an override' => [
			'',
			self::TEMPLATE,
			[
				self::possible(1, 'nope', 'Extended'),
				self::possible(2, 'nope', 'Extended'),
				self::possible(3, 'nope', 'Extended'),
				self::possible(5, 'nope', 'Grid'),
				self::possible(7, 'nope', 'Grid'),
				self::possibleControl(10, 'nope'),
				"11 orisai.nette.latteForms.possiblyContainerAsControl Component 'box' on form 'form' may be a container, not a"
					. ' control (Extended, Extending).',
				self::possibleControl(14, 'box.nope'),
				"19 orisai.nette.latteForms.possiblyUnknownForm Component 'grid' may not be a form (Extended, Extending).",
				$own,
				"27 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			],
		];

		yield 'of an abstract class, which renders nothing itself' => [
			'abstract ',
			self::TEMPLATE,
			[
				self::through(1, 'nope', 'Extended', 'Extending'),
				"2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Extended.",
				"3 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Extended.",
				self::given(5, 'nope', 'Grid', 'Extending'),
				"7 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Grid.",
				self::given(10, 'nope', $form, 'Extending'),
				self::given(11, 'box', $form, 'Extending'),
				self::given(14, 'nope', 'Nette\\Forms\\Container', 'Extending'),
				self::through(19, 'grid', 'Extending', 'Extending'),
				$own,
				self::given(27, 'nope', $form, 'Extending'),
			],
		];

		yield 'in an included template' => [
			'',
			"{include 'part.latte'}",
			[
				self::possible(1, 'nope', 'Extended'),
				self::possible(2, 'nope', 'Extended'),
				self::possible(3, 'nope', 'Extended'),
				self::possible(5, 'nope', 'Grid'),
				self::possible(7, 'nope', 'Grid'),
				self::possibleControl(10, 'nope'),
				"11 orisai.nette.latteForms.possiblyContainerAsControl Component 'box' on form 'form' may be a container, not a"
					. ' control (Extended, Extending).',
				self::possibleControl(14, 'box.nope'),
				"19 orisai.nette.latteForms.possiblyUnknownForm Component 'grid' may not be a form (Extended, Extending).",
				$own,
				"27 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			],
		];

		yield 'in a form opened by the including template' => [
			'',
			"{form form}{include 'part.latte'}{/form}",
			[
				self::possibleControl(1, 'nope'),
				"2 orisai.nette.latteForms.possiblyContainerAsControl Component 'box' on form 'form' may be a container, not a"
					. ' control (Extended, Extending).',
			],
		];

		yield 'of names the adds of other files decide' => [
			'',
			self::ADDED_ELSEWHERE,
			[
				self::possible(1, 'wired', 'Extended'),
				self::possible(2, 'wired', 'Grid'),
				self::possibleControl(4, 'wired'),
			],
		];

		yield 'by every form macro taking a control' => [
			'',
			self::EVERY_MACRO,
			[
				self::possibleControl(2, 'one'),
				self::possibleControl(3, 'two'),
				self::possibleControl(4, 'three'),
				self::possibleControl(5, 'four'),
				self::possibleControl(6, 'five'),
				self::possibleControl(9, 'box.six'),
				self::possibleControl(10, 'box.seven'),
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataExtended
	 */
	public function testTheReadsOfATemplateAnOverridingSubclassInherits(
		string $modifier,
		string $template,
		array $expected
	): void
	{
		$this->write(
			'Extended',
			$modifier . "class Extended extends Nette\\Application\\UI\\Control\n{\n"
				. str_replace("self::class . '.latte'", "'Extending.latte'", self::RENDERING) . "\n}",
		);
		if ($template === self::ADDED_ELSEWHERE) {
			$this->write('Wiring', <<<'PHP'
final class Wiring
{

	public function wire(Extended $extended, Grid $grid): void
	{
		$extended->addComponent(new Grid(), 'wired');
		$grid->addComponent(new Grid(), 'wired');
		$extended->getComponent('form')->addText('wired');
	}

}
PHP);
		}

		if (strpos($template, "{include 'part.latte'}") !== false) {
			$this->project->write(
				'src/part.latte',
				strpos($template, '{form') === 0 ? "{input nope}\n{input box}\n" : self::TEMPLATE,
			);
		}

		self::assertSame($expected, $this->findings('Extending', self::OVERRIDE, $template, 'closed', 'Extended'));
		if ($template === self::ADDED_ELSEWHERE) {
			self::assertStringStartsWith(
				'Code outside the method building the form may add it: ',
				(string) $this->tip(4, "Control 'wired' may not exist on form 'form' (Extended, Extending)."),
			);
			self::assertStringEndsWith(
				' The form may be another one: the subclass Extending overrides offsetGet().',
				(string) $this->tip(4, "Control 'wired' may not exist on form 'form' (Extended, Extending)."),
			);
		}

		if ($modifier !== '' || $template !== self::TEMPLATE) {
			return;
		}

		$tips = [
			5 => [
				"Component 'nope' may not exist on Grid.",
				'None of the 2 renderers of the template, Extended, Extending, declares its factory. Something else may add it'
					. ' there: the subclass Extending overrides offsetGet(). Check {ifset $control[\'nope\']} before reading it.',
			],
			10 => [
				"Control 'nope' may not exist on form 'form' (Extended, Extending).",
				'It is missing on the forms of Extended, Extending. The form may be another one: the subclass Extending'
					. ' overrides offsetGet().',
			],
			11 => [
				"Component 'box' on form 'form' may be a container, not a control (Extended, Extending).",
				'It is a container on the forms of Extended, Extending. The form may be another one: the subclass Extending'
					. ' overrides offsetGet().',
			],
			19 => [
				"Component 'grid' may not be a form (Extended, Extending).",
				'It is not a form on Extended, Extending. The component may be another one: the subclass Extending overrides'
					. ' offsetGet().',
			],
		];
		foreach ($tips as $line => [$message, $tip]) {
			self::assertSame($tip, $this->tip($line, $message));
		}
	}

	private function tip(int $line, string $message): ?string
	{
		return $this->project->tipOf($this->project->path('src/Extending.latte'), $line, $message);
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function dataAddedElsewhere(): iterable
	{
		yield 'no override' => [
			'',
			[
				"1 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on WideWidget.",
				"2 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on Grid.",
				"4 orisai.nette.component.possiblyNoSuchComponent Control 'wired' may not exist on form 'form' (WideWidget).",
			],
		];

		yield 'an override' => [
			self::OVERRIDE,
			[
				self::through(1, 'wired', 'WideWidget', 'WideWidget'),
				self::given(2, 'wired', 'Grid', 'WideWidget'),
				self::given(4, 'wired', 'Nette\Application\UI\Form', 'WideWidget'),
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataAddedElsewhere
	 */
	public function testTheReadsTheAddsOfOtherFilesDecide(string $override, array $expected): void
	{
		$this->write('Wiring', <<<'PHP'
final class Wiring
{

	public function wire(WideWidget $widget, Grid $grid): void
	{
		$widget->addComponent(new Grid(), 'wired');
		$grid->addComponent(new Grid(), 'wired');
		$widget->getComponent('form')->addText('wired');
	}

}
PHP);
		self::assertSame($expected, $this->findings('WideWidget', $override, self::ADDED_ELSEWHERE, 'open'));
	}

	/**
	 * @return list<string>
	 */
	private function findings(
		string $class,
		string $override,
		string $template,
		string $projectType,
		?string $parent = null
	): array
	{
		$this->write('Grid', <<<'PHP'
/** @orisai-nette-component-generic */ final class Grid extends Nette\Application\UI\Control
{

	protected function createComponentHeld(): Nette\Application\UI\Form
	{
		return new Nette\Application\UI\Form();
	}

	public function render(): void
	{
	}

}
PHP);
		$this->write('OwnForm', <<<'PHP'
/** @orisai-nette-component-generic */ final class OwnForm extends Nette\Application\UI\Form
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Nette\Forms\Controls\TextInput();
	}

}
PHP);
		$this->write(
			$class,
			$parent === null
				? "final class $class extends Nette\\Application\\UI\\Control\n{\n" . $override . self::RENDERING . "\n}"
				: "final class $class extends $parent\n{\n" . $override . "\n}",
		);
		$this->project->write('src/' . $class . '.latte', $template . "\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => $projectType,
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'component' => ['scopes' => ['traceOutside' => true]],
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos($message['file'], '.latte') !== false) {
				$findings[] = sprintf(
					'%d %s %s',
					$message['line'],
					(string) $message['identifier'],
					$message['message'],
				);
			}
		}

		natsort($findings);

		return array_values($findings);
	}

	private static function through(int $line, string $name, string $owner, string $overriding): string
	{
		return sprintf(
			"%d orisai.nette.component.childReadOpaque Component '%s' of %s is read through %s::offsetGet(), which overrides"
				. " the component model's: the read is not checked.",
			$line,
			$name,
			$owner,
			$overriding,
		);
	}

	private static function possible(int $line, string $name, string $owner): string
	{
		return sprintf(
			"%d orisai.nette.component.possiblyNoSuchComponent Component '%s' may not exist on %s.",
			$line,
			$name,
			$owner,
		);
	}

	private static function possibleControl(int $line, string $path): string
	{
		return sprintf(
			"%d orisai.nette.component.possiblyNoSuchComponent Control '%s' may not exist on form 'form' (Extended, Extending).",
			$line,
			$path,
		);
	}

	private static function given(int $line, string $name, string $owner, string $overriding): string
	{
		return sprintf(
			"%d orisai.nette.component.childReadOpaque Component '%s' of %s is read from a component given by %s::offsetGet(),"
				. " which overrides the component model's: the read is not checked.",
			$line,
			$name,
			$owner,
			$overriding,
		);
	}

	private function write(string $class, string $code): void
	{
		$this->project->write('src/' . $class . '.php', "<?php declare(strict_types = 1);\n\n" . $code . "\n");
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
	}

}
