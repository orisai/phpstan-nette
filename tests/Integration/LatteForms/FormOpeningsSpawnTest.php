<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function explode;
use function sort;
use function str_replace;
use function strncmp;
use function ucfirst;

/**
 * What a `{form}` opens: a component the renderers may not hold or may hold as something else than a form, and a form
 * given by a value.
 */
final class FormOpeningsSpawnTest extends BaseTestCase
{

	private const NO_FACTORY = 'No renderer of the template holds it, and none declares its factory.';

	private const OPAQUE = 'formOpaque The form is not named by a constant: the names in it are not checked. | Name the form'
		. ' by a constant to check them.';

	private const NOT_A_FORM = "possiblyUnknownForm Component 'grid' may not be a form (Panel, Table). | It is not a form on"
		. ' Table. It is a form on Panel.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('form-openings');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @param array<string, string> $templates
	 * @param list<string> $expected
	 *
	 * @dataProvider provideOneRenderer
	 */
	public function testOneRenderer(array $templates, array $expected): void
	{
		$this->control('Panel', self::form('edit') . self::form('grid') . self::form('second', 'only'));

		self::assertSame($expected, $this->analyse($templates));
	}

	/**
	 * @return Generator<string, array{array<string, string>, list<string>}>
	 */
	public static function provideOneRenderer(): Generator
	{
		$missing = "noSuchComponent Component 'nope' does not exist on Nette\\Application\\UI\\Control. | " . self::NO_FACTORY;

		yield 'a component no factory creates' => [
			['panel' => "{form nope}{input x}{/form}\n<form n:name=\"nope\"><input n:name=\"x\"></form>\n{formContext nope}{/formContext}"],
			["panel:1 $missing", "panel:2 $missing", "panel:3 $missing"],
		];

		yield 'a checked component' => [
			['panel' => '{ifset $control[\'nope\']}{form nope}{input x}{/form}{/ifset}'],
			["panel:1 formOpaque Form 'nope' is not known: the names in it are not checked. | What the component 'nope' of"
				. ' Panel is, is not known.'],
		];

		yield 'a value whose type carries the form' => [
			[
				'panel' => "{var \$f = \$control['edit']}\n{form \$f}{input name}{input gone}{/form}\n"
					. "{form \$f}{formContainer address}{input street}{input gone}{/formContainer}{/form}\n"
					. "{form \$f}{input address}{formContainer name}{/formContainer}{/form}\n"
					. "<form n:name=\"\$f\"><input n:name=\"gone\"></form>\n"
					. "{form \$control['edit']}{include '_part.latte'}{/form}",
				'_part' => '{input name}{input gone}',
			],
			[
				'_part:1 ' . self::unknown('gone', "\$control['edit']"),
				'panel:2 ' . self::unknown('gone', '$f'),
				'panel:3 ' . self::unknown('address.gone', '$f'),
				"panel:4 containerAsControl Component 'address' on form '\$f' is a container, not a control"
					. ' (Nette\Application\UI\Form).',
				"panel:4 controlAsContainer Component 'name' on form '\$f' is a control, not a container"
					. ' (Nette\Application\UI\Form).',
				'panel:5 ' . self::unknown('gone', '$f'),
			],
		];

		yield 'a value of two forms, a name of only one may be missing' => [
			[
				'panel' => "{var \$f = rand(0, 1) === 0 ? \$control['edit'] : \$control['second']}\n"
					. '{form $f}{input name}{input only}{input gone}{/form}',
			],
			[
				'panel:2 ' . self::unknown('gone', '$f'),
				'panel:2 possiblyNoSuchComponent Control \'name\' may not exist on form \'$f\' (Nette\Application\UI\Form).'
					. ' | It exists on the form of Nette\Application\UI\Form on some paths only. Check it with {ifset $form[\'name\']} first.',
				'panel:2 possiblyNoSuchComponent Control \'only\' may not exist on form \'$f\' (Nette\Application\UI\Form).'
					. ' | It exists on the form of Nette\Application\UI\Form on some paths only. Check it with {ifset $form[\'only\']} first.',
			],
		];

		yield 'a value without a shape, and two values on a line' => [
			[
				'panel' => "{varType Nette\\Application\\UI\\Form \$given}\n{form \$given}{input gone}{/form}\n"
					. "{form \$control['edit']}{input gone}{/form}{form \$control['second']}{input gone}{/form}",
			],
			['panel:2 ' . self::OPAQUE, 'panel:3 ' . self::OPAQUE, 'panel:3 ' . self::OPAQUE],
		];

		$added = static fn (string $name, string $form, string $class): string => 'possiblyNoSuchComponent'
			. " Control '$name' may not exist on form '$form' ($class). | A template adds a component of the name, or of one"
			. ' that is no constant.';
		$application = 'Nette\Application\UI\Form';

		yield 'controls a template adds' => [
			[
				'panel' => "{var \$f = \$control['edit']}{do \$f->addText('late')}{do \$f['set'] = new Nette\Forms\Controls\TextInput()}\n"
					. "{form \$f}{input late}{/form}\n{form \$f}{input set}{/form}\n{form \$f}{input gone}{/form}\n"
					. '{form edit}{input late}{/form}',
			],
			[
				'panel:2 ' . $added('late', '$f', $application),
				'panel:3 ' . $added('set', '$f', $application),
				'panel:4 ' . self::unknown('gone', '$f'),
				'panel:5 ' . $added('late', 'edit', 'Panel'),
			],
		];

		yield 'a control a template adds by a name of no constant' => [
			['panel' => "{var \$f = \$control['edit']}{do \$f->addText(uniqid())}\n{form \$f}{input gone}{/form}"],
			['panel:2 ' . $added('gone', '$f', $application)],
		];

		yield 'names given by values in a known form' => [
			['panel' => "{foreach ['a', 'b'] as \$name}\n{form edit}{input \$name}{/form}\n{form \$control['edit']}{input \$name}{/form}\n{/foreach}"],
			[],
		];
	}

	/**
	 * @param array<string, string> $templates
	 * @param list<string> $expected
	 *
	 * @dataProvider provideTwoRenderers
	 */
	public function testTwoRenderers(array $templates, array $expected): void
	{
		$this->control('Panel', self::form('edit') . self::form('grid'));
		$this->control(
			'Table',
			"\tprotected function createComponentGrid(): Grid\n\t{\n\t\treturn new Grid();\n\t}\n\n" . self::form(
				'list',
			),
		);
		$this->project->write(
			'src/Grid.php',
			"<?php declare(strict_types = 1);\n\nfinal class Grid extends Nette\\Application\\UI\\Control\n{\n\n}\n",
		);

		self::assertSame($expected, $this->analyse($templates));
	}

	/**
	 * @return Generator<string, array{array<string, string>, list<string>}>
	 */
	public static function provideTwoRenderers(): Generator
	{
		yield 'a component neither holds' => [
			['panel' => '{form nope}{input x}{/form}'],
			[
				"panel:1 noSuchComponent Component 'nope' does not exist on Nette\\Application\\UI\\Control. | "
					. self::NO_FACTORY . ' The template is rendered by Panel, Table.',
			],
		];

		yield 'a component one holds' => [
			['panel' => '{form edit}{input name}{/form}'],
			[
				"panel:1 possiblyNoSuchComponent Component 'edit' may not exist on Nette\\Application\\UI\\Control. | 1 of the 2"
					. ' renderers of the template holds it; it is missing on Table. The names in the form are checked only on the'
					. " renderers holding it. Check {ifset \$control['edit']} before reading it.",
			],
		];

		yield 'a form on one of them' => [
			['panel' => '{form grid}{input name}{/form}'],
			['panel:1 ' . self::NOT_A_FORM],
		];

		$isForm = 'instanceof Nette\Forms\Form';

		yield 'a form on one of them, checked to be one' => [
			[
				'panel' => "{if \$control['grid'] $isForm}{form grid}{input name}{/form}{/if}\n"
					. "<div n:if=\"\$control['grid'] $isForm\"><form n:name=\"grid\"><input n:name=\"name\"></form></div>\n"
					. "{if \$control->getComponent('grid') $isForm}{form grid}{input name}{/form}{/if}\n"
					. "{if \$control->getComponent('grid', false) $isForm}{form grid}{input name}{/form}{/if}\n"
					. "{var \$grid = \$control['grid']}{if \$grid $isForm}{form \$grid}{input name}{/form}{/if}\n",
			],
			[],
		];

		yield 'a form on one of them, checked to be one through a variable' => [
			[
				'panel' => "{var \$a = \$control['grid']}{if \$a $isForm}{form grid}{input name}{/form}{/if}\n"
					. "{var \$b = \$control->getComponent('grid', false)}{if \$b $isForm}{form grid}{input name}{/form}{/if}\n",
			],
			[],
		];

		yield 'a form on one of them, a variable checked that may hold another component' => [
			[
				'panel' => "{var \$a = \$control['grid']}{if \$a $isForm}{/if}{form grid}{input name}{/form}\n"
					. "{var \$b = \$control['grid']}{var \$b = new Nette\Forms\Form}{if \$b $isForm}{form grid}{input name}{/form}{/if}\n"
					. "{var \$c = \$control['other']}{if \$c $isForm}{form grid}{input name}{/form}{/if}\n",
			],
			[
				'panel:1 ' . self::NOT_A_FORM,
				'panel:2 ' . self::NOT_A_FORM,
				"panel:3 noSuchComponent Component 'other' does not exist on Nette\\Application\\UI\\Control. | "
					. self::NO_FACTORY . ' The template is rendered by Panel, Table.',
				'panel:3 ' . self::NOT_A_FORM,
			],
		];

		yield 'a form on one of them, checked to exist only or around another tag' => [
			[
				'panel' => "{ifset \$control['grid']}{form grid}{input name}{/form}{/ifset}\n"
					. "{if \$control['grid'] $isForm}{/if}{form grid}{input name}{/form}\n",
			],
			['panel:1 ' . self::NOT_A_FORM, 'panel:2 ' . self::NOT_A_FORM],
		];
	}

	/**
	 * @group nette33
	 */
	public function testAScopeMayReadAContainerOfAnotherForm(): void
	{
		$this->control('Panel', self::form('edit'));

		self::assertSame(
			[],
			$this->analyse([
				'panel' => "{form edit}{include '_part.latte'}{/form}",
				'_part' => '{form scope address}{input street}{/form}',
			]),
		);
		self::assertSame(
			[
				"panel:1 formOpaque Form 'nope' is not known: the names in it are not checked. | What the component 'nope' of"
					. ' Panel is, is not known.',
			],
			$this->analyse(['panel' => '{form scope nope}{input x}{/form}', '_part' => 'text']),
		);
	}

	private static function unknown(string $path, string $form): string
	{
		return "noSuchComponent Control '$path' does not exist on form '$form' (Nette\\Application\\UI\\Form).";
	}

	private static function form(string $name, string $control = 'name'): string
	{
		$method = 'createComponent' . ucfirst($name);

		return <<<PHP
	protected function $method(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addText('$control');
		\$form->addContainer('address')->addText('street');

		return \$form;
	}


PHP;
	}

	private function control(string $class, string $members): void
	{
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
		\$template->setFile(__DIR__ . '/panel.latte');
		\$template->render();
	}

$members
}

PHP);
	}

	/**
	 * The findings of the names and forms of the templates.
	 *
	 * @param array<string, string> $templates name without the extension => source
	 * @return list<string>
	 */
	private function analyse(array $templates): array
	{
		foreach ($templates as $name => $source) {
			$this->project->write("src/$name.latte", $source . "\n");
		}

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'projectType' => 'closed',
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = str_replace(
				['orisai.nette.latteForms.', 'orisai.nette.component.'],
				'',
				(string) $message['identifier'],
				$count,
			);
			if ($count === 0) {
				continue;
			}

			$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
			$findings[] = basename($message['file'], '.latte') . ":{$message['line']} $identifier {$message['message']}"
				. ($tip === null || strncmp($tip, 'Generated by ', 13) === 0 ? '' : ' | ' . explode("\n", $tip)[0]);
		}

		sort($findings);

		return $findings;
	}

}
