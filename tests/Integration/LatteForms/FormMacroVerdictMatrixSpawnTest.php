<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use OriPhpstan\Nette\LatteForms\LatteFormsRule;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_keys;
use function dirname;
use function in_array;
use function sort;
use function sprintf;
use function str_replace;
use function strlen;
use function strpos;
use function substr;

// Every form macro naming what the form of its renderers lacks, in `{form}` and `<form n:name>`, for the renderers a
// project has: a final and a non-final control, a presenter, a form a factory class builds, a bare
// Nette\Application\UI\Form, and abstract controls rendering the template for their concrete subclasses. A form whose
// builder adds nothing (`return new AppForm();`) is never closed, so neither is an abstract join with such a subclass. An
// abstract renderer's form is open for a subclass the analysis does not scan in an open project, and what an abstract
// factory declares (no shape to identify a component by); in a closed one it is the join of its concrete subclasses'
// forms, open where one of them gives no form (AbstractMixed).
final class FormMacroVerdictMatrixSpawnTest extends BaseTestCase
{

	private const MACROS = "{form form}\n"
		. "\t{input name}\n"
		. "\t{input missing}\n"
		. "\t{label missing /}\n"
		. "\t{inputError missing}\n"
		. "\t{formContainer missing}{input name}{/formContainer}\n"
		. "\t<input n:name=\"missing\">\n"
		. "\t{formContainer box}{input missing}{/formContainer}\n"
		. "{/form}\n"
		. "<form n:name=\"form\">\n"
		. "\t<input n:name=\"name\">\n"
		. "\t<input n:name=\"missing\">\n"
		. "</form>\n"
		. "{form form}\n"
		. "\t{input box}\n"
		. "\t{label send /}\n"
		. "\t{formContainer name}{/formContainer}\n"
		. "{/form}\n";

	private const ABSENT = [
		3 => ['missing'],
		4 => ['missing'],
		5 => ['missing'],
		6 => ['missing', 'missing.name'],
		7 => ['missing'],
		8 => ['box.missing'],
		12 => ['missing'],
	];

	private const BUILD = "\$form = new AppForm();\n"
		. "\t\t\$form->addText('name');\n"
		. "\t\t\$form->addContainer('box')->addText('inner');\n"
		. "\t\t\$form->addSubmit('send');\n\n"
		. "\t\treturn \$form;";

	private const RENDERERS = [
		'Plain' => 'PlainControl',
		'NonFinal' => 'NonFinalControl',
		'Bare' => 'BareControl',
		'Presenter' => 'PlainPresenter',
		'Factory' => 'FactoryControl',
		'AbstractOwn' => 'AbstractOwn0, AbstractOwnBase',
		'AbstractForms' => 'AbstractForms0, AbstractForms1, AbstractFormsBase',
		'AbstractComponent' => 'AbstractComponent0, AbstractComponent1, AbstractComponentBase',
		'AbstractMixed' => 'AbstractMixed0, AbstractMixed1, AbstractMixedBase',
		'Empty' => 'EmptyControl',
		'AbstractEmpty' => 'AbstractEmpty0, AbstractEmpty1, AbstractEmptyBase',
		'AbstractInterface' => 'AbstractInterface0, AbstractInterfaceBase',
		'AbstractTrait' => 'AbstractTrait0, AbstractTraitBase',
	];

	/**
	 * @return iterable<string, array{string, list<string>, list<string>}>
	 */
	public static function dataProjectTypes(): iterable
	{
		$concrete = ['Plain', 'NonFinal', 'Bare', 'Presenter', 'Factory'];
		$closedAbstract = ['AbstractOwn', 'AbstractForms', 'AbstractComponent', 'AbstractInterface', 'AbstractTrait'];

		yield 'open' => ['open', $concrete, [...$concrete, 'AbstractOwn']];

		yield 'closed' => ['closed', [...$concrete, ...$closedAbstract], [...$concrete, ...$closedAbstract]];
	}

	/**
	 * @param list<string> $absent
	 * @param list<string> $mismatched
	 *
	 * @dataProvider dataProjectTypes
	 */
	public function testAMacroNamingWhatTheFormLacksIsReported(
		string $projectType,
		array $absent,
		array $mismatched
	): void
	{
		$expected = [];
		foreach (self::RENDERERS as $template => $renderers) {
			if (in_array($template, $absent, true)) {
				foreach (self::ABSENT as $line => $names) {
					foreach ($names as $name) {
						$expected[] = sprintf(
							"%s.latte:%d %s Control '%s' does not exist on form 'form' (%s).",
							$template,
							$line,
							LatteFormsRule::UNKNOWN_CONTROL_IDENTIFIER,
							$name,
							$renderers,
						);
					}
				}
			}

			if (in_array($template, $mismatched, true)) {
				$expected[] = sprintf(
					"%s.latte:15 %s Component 'box' on form 'form' is a container, not a control (%s).",
					$template,
					LatteFormsRule::CONTAINER_AS_CONTROL_IDENTIFIER,
					$renderers,
				);
				$expected[] = sprintf(
					"%s.latte:16 %s Control 'send' on form 'form' is a Nette\\Forms\\Controls\\SubmitButton, which renders no label (%s).",
					$template,
					LatteFormsRule::LABELLESS_CONTROL_IDENTIFIER,
					$renderers,
				);
				$expected[] = sprintf(
					"%s.latte:17 %s Component 'name' on form 'form' is a control, not a container (%s).",
					$template,
					LatteFormsRule::CONTROL_AS_CONTAINER_IDENTIFIER,
					$renderers,
				);
			}
		}

		sort($expected);
		$found = self::findings($projectType);
		self::assertContains(
			"Plain.latte:3 orisai.nette.latteForms.unknownControl Control 'missing' does not exist on form 'form' (PlainControl).",
			$found,
		);
		self::assertSame($expected, $found);
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $projectType): array
	{
		$project = ScratchProject::create('form-macro-verdict');
		try {
			self::seed($project);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'projectType' => $projectType,
					'fileExtensions' => ['php', 'latte'],
					'bootstrapFiles' => [
						dirname(__DIR__, 3) . '/tests/autoload.php',
						$project->path('src/autoload.php'),
					],
					'excludePaths' => [$project->path('src/autoload.php')],
					'orisai' => [
						'nette' => [
							'latte' => [
								'enabled' => true,
								'discovery' => [
									'enabled' => true,
									'storePath' => $project->path('discovery'),
								],
							],
						],
					],
				],
				['src'],
			);
			self::assertSame([], $result['errors'], $result['stderr']);

			$found = [];
			foreach ($result['messages'] as $message) {
				if (strpos((string) $message['identifier'], 'orisai.nette.latteForms.') !== 0) {
					continue;
				}

				$found[] = sprintf(
					'%s:%d %s %s',
					substr($message['file'], strlen($project->path('src/'))),
					$message['line'],
					$message['identifier'],
					$message['message'],
				);
			}

			sort($found);

			return $found;
		} finally {
			$project->cleanup();
		}
	}

	private static function seed(ScratchProject $project): void
	{
		$build = self::BUILD;
		$factory = static fn (string $return, string $body): string => "\tprotected function createComponentForm(): $return\n\t{\n\t\t$body\n\t}\n\n";
		$render = static fn (string $template): string => "\tpublic function render(): void\n\t{\n"
			. "\t\t\$this->template->setFile(__DIR__ . '/$template.latte');\n"
			. "\t\t\$this->template->render();\n\t}\n\n";
		$class = static fn (string $header, string $body): string => "$header\n{\n\n$body}\n\n";
		$abstract = static fn (string $template, string $return): string => $class(
			"abstract class {$template}Base extends Nette\\Application\\UI\\Control",
			$render($template) . "\tabstract protected function createComponentForm(): $return;\n\n",
		);
		$component = 'Nette\\ComponentModel\\IComponent';

		$sources = [
			'Plain' => $class(
				'final class PlainControl extends Nette\\Application\\UI\\Control',
				$render('Plain') . $factory('AppForm', $build),
			),
			'NonFinal' => $class(
				'class NonFinalControl extends Nette\\Application\\UI\\Control',
				$render('NonFinal') . $factory('AppForm', $build),
			),
			'Bare' => $class(
				'final class BareControl extends Nette\\Application\\UI\\Control',
				$render('Bare') . $factory(
					'Nette\\Application\\UI\\Form',
					str_replace('new AppForm()', 'new Nette\\Application\\UI\\Form()', $build),
				),
			),
			'Presenter' => $class(
				'final class PlainPresenter extends Nette\\Application\\UI\\Presenter',
				"\tpublic function renderDefault(): void\n\t{\n"
					. "\t\t\$this->template->setFile(__DIR__ . '/Presenter.latte');\n\t}\n\n"
					. $factory('AppForm', $build),
			),
			'Factory' => $class('final class AppFormFactory', "\tpublic function create(): AppForm\n\t{\n\t\t$build\n\t}\n\n")
				. $class(
					'final class FactoryControl extends Nette\\Application\\UI\\Control',
					"\tprivate AppFormFactory \$factory;\n\n"
						. "\tpublic function __construct(AppFormFactory \$factory)\n\t{\n\t\t\$this->factory = \$factory;\n\t}\n\n"
						. $render('Factory') . $factory('AppForm', 'return $this->factory->create();'),
				),
			'AbstractOwn' => $class(
				'abstract class AbstractOwnBase extends Nette\\Application\\UI\\Control',
				$render('AbstractOwn') . $factory('AppForm', $build),
			)
				. $class('final class AbstractOwn0 extends AbstractOwnBase', ''),
			'AbstractForms' => $abstract('AbstractForms', 'AppForm')
				. $class('final class AbstractForms0 extends AbstractFormsBase', $factory('AppForm', $build))
				. $class(
					'final class AbstractForms1 extends AbstractFormsBase',
					$factory('AppForm', str_replace("\t\treturn", "\t\t\$form->addText('extra');\n\t\treturn", $build)),
				),
			'AbstractComponent' => $abstract('AbstractComponent', $component)
				. $class('final class AbstractComponent0 extends AbstractComponentBase', $factory($component, $build))
				. $class('final class AbstractComponent1 extends AbstractComponentBase', $factory($component, $build)),
			'AbstractMixed' => $abstract('AbstractMixed', $component)
				. $class('final class AbstractMixed0 extends AbstractMixedBase', $factory($component, $build))
				. $class(
					'final class AbstractMixed1 extends AbstractMixedBase',
					$factory($component, 'return new Nette\\Forms\\Controls\\TextInput();'),
				),
			'Empty' => $class(
				'final class EmptyControl extends Nette\\Application\\UI\\Control',
				$render('Empty') . $factory('AppForm', 'return new AppForm();'),
			),
			'AbstractEmpty' => $abstract('AbstractEmpty', 'AppForm')
				. $class('final class AbstractEmpty0 extends AbstractEmptyBase', $factory('AppForm', 'return new AppForm();'))
				. $class('final class AbstractEmpty1 extends AbstractEmptyBase', $factory('AppForm', $build)),
			'AbstractInterface' => "interface HasForm\n{\n\n\tpublic function createComponentForm(): AppForm;\n\n}\n\n"
				. $class(
					'abstract class AbstractInterfaceBase extends Nette\\Application\\UI\\Control implements HasForm',
					$render('AbstractInterface'),
				)
				. $class(
					'final class AbstractInterface0 extends AbstractInterfaceBase',
					str_replace('protected function', 'public function', $factory('AppForm', $build)),
				),
			'AbstractTrait' => "trait RequiresForm\n{\n\n\tabstract protected function createComponentForm(): AppForm;\n\n}\n\n"
				. $class(
					'abstract class AbstractTraitBase extends Nette\\Application\\UI\\Control',
					"\tuse RequiresForm;\n\n" . $render('AbstractTrait'),
				)
				. $class('final class AbstractTrait0 extends AbstractTraitBase', $factory('AppForm', $build)),
		];

		$project->write(
			'src/AppForm.php',
			"<?php declare(strict_types = 1);\n\nfinal class AppForm extends Nette\\Application\\UI\\Form\n{\n\n}\n",
		);
		$autoload = "<?php declare(strict_types = 1);\n\nrequire_once __DIR__ . '/AppForm.php';\n";
		foreach (array_keys(self::RENDERERS) as $template) {
			$project->write("src/$template.php", "<?php declare(strict_types = 1);\n\n" . $sources[$template]);
			$project->write("src/$template.latte", self::MACROS);
			$autoload .= "require_once __DIR__ . '/$template.php';\n";
		}

		$project->write('src/autoload.php', $autoload);
	}

}
