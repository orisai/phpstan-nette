<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use OriPhpstan\Nette\LatteForms\LatteFormsRule;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function dirname;
use function implode;
use function preg_match;
use function sort;
use function sprintf;
use function str_replace;
use function strlen;
use function strpos;
use function substr;

/**
 * Every form macro naming what the form of its renderers lacks, in `{form}` and `<form n:name>`, for every kind of
 * renderer, abstract ones in a closed and an open project.
 */
final class FormMacroVerdictMatrixSpawnTest extends BaseTestCase
{

	private const MACROS = "{form form}\n"
		. "\t{if rand(0, 1) === 1}{input name}{/if}\n"
		. "\t{if rand(0, 1) === 1}{input missing}{/if}\n"
		. "\t{if rand(0, 1) === 1}{label missing /}{/if}\n"
		. "\t{if rand(0, 1) === 1}{inputError missing}{/if}\n"
		. "\t{if rand(0, 1) === 1}{formContainer missing}{input name}{/formContainer}{/if}\n"
		. "\t{if rand(0, 1) === 1}<input n:name=\"missing\">{/if}\n"
		. "\t{if rand(0, 1) === 1}{formContainer box}{input missing}{/formContainer}{/if}\n"
		. "{/form}\n"
		. "<form n:name=\"form\">\n"
		. "\t{if rand(0, 1) === 1}<input n:name=\"name\">{/if}\n"
		. "\t{if rand(0, 1) === 1}<input n:name=\"missing\">{/if}\n"
		. "</form>\n"
		. "{form form}\n"
		. "\t{if rand(0, 1) === 1}{input box}{/if}\n"
		. "\t{if rand(0, 1) === 1}{label send /}{/if}\n"
		. "\t{if rand(0, 1) === 1}{formContainer name}{/formContainer}{/if}\n"
		. "{/form}\n";

	private const ABSENT = 'absent';

	private const CONTAINER_AS_CONTROL = 'containerAsControl';

	private const LABELLESS = 'labelless';

	private const CONTROL_AS_CONTAINER = 'controlAsContainer';

	private const NO_FORM = 'noForm';

	private const POSSIBLY = 'possibly ';

	private const KINDS = [
		self::ABSENT => [
			LatteFormsRule::UNKNOWN_CONTROL_IDENTIFIER,
			LatteFormsRule::POSSIBLY_UNKNOWN_CONTROL_IDENTIFIER,
			"Control '%s' %s on form 'form' (%s).",
			['does not exist', 'may not exist'],
			'It exists on %s.',
		],
		self::CONTAINER_AS_CONTROL => [
			LatteFormsRule::CONTAINER_AS_CONTROL_IDENTIFIER,
			LatteFormsRule::POSSIBLY_CONTAINER_AS_CONTROL_IDENTIFIER,
			"Component '%s' on form 'form' %s a container, not a control (%s).",
			['is', 'may be'],
			'It is a container on %s.',
		],
		self::LABELLESS => [
			LatteFormsRule::LABELLESS_CONTROL_IDENTIFIER,
			LatteFormsRule::POSSIBLY_LABELLESS_CONTROL_IDENTIFIER,
			"Control '%s' on form 'form' %s a Nette\\Forms\\Controls\\SubmitButton, which renders no label (%s).",
			['is', 'may be'],
			'It renders no label on %s.',
		],
		self::CONTROL_AS_CONTAINER => [
			LatteFormsRule::CONTROL_AS_CONTAINER_IDENTIFIER,
			LatteFormsRule::POSSIBLY_CONTROL_AS_CONTAINER_IDENTIFIER,
			"Component '%s' on form 'form' %s a control, not a container (%s).",
			['is', 'may be'],
			'It is a control on %s.',
		],
		self::NO_FORM => [
			LatteFormsRule::UNKNOWN_FORM_IDENTIFIER,
			LatteFormsRule::POSSIBLY_UNKNOWN_FORM_IDENTIFIER,
			"Component '%s' %s a form (%s).",
			['is not', 'may not be'],
			'It is a form on %s.',
		],
	];

	private const OPENINGS = [
		[1, self::NO_FORM, 'form'],
		[10, self::NO_FORM, 'form'],
		[14, self::NO_FORM, 'form'],
	];

	/** The names of the macros, per line, that the form of the matrix lacks. */
	private const MISSING = [
		[3, self::ABSENT, 'missing'],
		[4, self::ABSENT, 'missing'],
		[5, self::ABSENT, 'missing'],
		[6, self::ABSENT, 'missing'],
		[7, self::ABSENT, 'missing'],
		[8, self::ABSENT, 'box.missing'],
		[12, self::ABSENT, 'missing'],
	];

	private const MISMATCHED = [
		[15, self::CONTAINER_AS_CONTROL, 'box'],
		[16, self::LABELLESS, 'send'],
		[17, self::CONTROL_AS_CONTAINER, 'name'],
	];

	private const HELD = [
		[2, self::ABSENT, 'name'],
		[8, self::ABSENT, 'box'],
		[11, self::ABSENT, 'name'],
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
		'AbstractMixed' => 'AbstractMixed0, AbstractMixedBase',
		'Empty' => 'EmptyControl',
		'AbstractEmpty' => 'AbstractEmpty0, AbstractEmpty1, AbstractEmptyBase',
		'AbstractInterface' => 'AbstractInterface0, AbstractInterfaceBase',
		'AbstractTrait' => 'AbstractTrait0, AbstractTraitBase',
	];

	/**
	 * @return iterable<string, array{string, array<string, list<array{int, string, string, 3?: string}>>}>
	 */
	public static function dataProjectTypes(): iterable
	{
		$closed = [...self::MISSING, ...self::MISMATCHED];
		$cells = [];
		foreach (['Plain', 'NonFinal', 'Bare', 'Presenter', 'Factory'] as $template) {
			$cells[$template] = $closed;
		}

		// A form proven to hold nothing lacks every name; a name inside the box it lacks is the box's finding alone.
		$cells['Empty'] = [
			...self::HELD,
			...self::without(self::MISSING, 8),
			...self::relabelled(self::MISMATCHED, self::ABSENT),
		];

		$subclass = 'The form of %s opened by: subclass, unfollowed_call.';
		$open = [
			'AbstractOwn' => [
				...self::possibly(self::MISSING, 'It is missing on the form of AbstractOwn0.'
					. ' The form of AbstractOwnBase opened by: subclass.'),
				...self::MISMATCHED,
			],
			'AbstractEmpty' => [
				...self::possibly(self::without(self::MISSING, 8), 'It is missing on the forms of AbstractEmpty0,'
					. ' AbstractEmpty1. ' . sprintf($subclass, 'AbstractEmptyBase')),
				...self::possibly([[8, self::ABSENT, 'box.missing']], 'It is missing on the form of AbstractEmpty1. '
					. sprintf($subclass, 'AbstractEmptyBase')),
				...self::possibly(
					[...self::HELD, ...self::MISMATCHED],
					'It is missing on the form of AbstractEmpty0. ' . sprintf($subclass, 'AbstractEmptyBase'),
					'the form of AbstractEmpty1',
				),
			],
		];
		foreach (['AbstractForms' => ['0', '1'], 'AbstractInterface' => ['0'], 'AbstractTrait' => ['0']] as $family => $subclasses) {
			$forms = self::formsOf($family, $subclasses);
			$why = sprintf($subclass, $family . 'Base');
			$open[$family] = [
				...self::possibly(self::MISSING, "It is missing on $forms. $why"),
				...self::possibly(self::MISMATCHED, $why, $forms),
			];
		}

		$unresolved = [
			'AbstractComponent' => [['0', '1'], 'The form of AbstractComponentBase is not resolved.'],
			'AbstractMixed' => [['0'], 'The form of AbstractMixedBase is not resolved.'],
		];
		$noForm = 'It is not a form on AbstractMixed1. It is a form on AbstractMixed0';
		$openings = [
			'AbstractComponent' => [],
			'AbstractMixed' => self::possibly(
				self::OPENINGS,
				"$noForm. What it is on AbstractMixedBase is not known.",
			),
		];
		foreach ($unresolved as $family => [$subclasses, $why]) {
			$forms = self::formsOf($family, $subclasses);
			$open[$family] = [
				...self::possibly(self::MISSING, "It is missing on $forms. $why"),
				...self::possibly(self::MISMATCHED, $why, $forms),
				...$openings[$family],
			];
		}

		yield 'open' => ['open', $cells + $open];

		$closedAbstract = [];
		foreach (['AbstractOwn', 'AbstractForms', 'AbstractComponent', 'AbstractInterface', 'AbstractTrait'] as $template) {
			$closedAbstract[$template] = $closed;
		}

		// A subclass proven to hold no box leaves the box of the join maybe there, and a name the others hold is
		// possibly missing; a name the box lacks is missing wherever the box is.
		$closedAbstract['AbstractEmpty'] = [
			...self::MISSING,
			...self::possibly(
				self::MISMATCHED,
				'It is missing on the form of AbstractEmpty0.',
				'the forms of AbstractEmpty1, AbstractEmptyBase',
			),
		];
		$closedAbstract['AbstractMixed'] = [
			...self::possibly(
				self::MISSING,
				'It is missing on the form of AbstractMixed0. The form of AbstractMixedBase opened by: unfollowed_call.',
			),
			...self::MISMATCHED,
			...self::possibly(self::OPENINGS, "$noForm, AbstractMixedBase."),
		];

		$checks = ['{ifset $form[\'name\']}', '{ifset $form[\'box\']}', 'n:ifset="$form[\'name\']"'];
		foreach (self::HELD as $index => $held) {
			foreach (
				[
					'AbstractEmpty' => ['the form of AbstractEmpty1', ' It is missing on the form of AbstractEmpty0.'],
					'AbstractMixed' => ['the form of AbstractMixed0', ''],
				] as $template => [$holder, $other]
			) {
				$closedAbstract[$template][] = self::possibly(
					[$held],
					"It exists on the form of {$template}Base on some paths only.$other Check it with $checks[$index] first.",
					$holder,
				)[0];
			}
		}

		yield 'closed' => ['closed', $cells + $closedAbstract];
	}

	/**
	 * @param array<string, list<array{int, string, string, 3?: string}>> $cells
	 *
	 * @dataProvider dataProjectTypes
	 */
	public function testAMacroNamingWhatTheFormLacksIsReported(string $projectType, array $cells): void
	{
		$expected = [];
		foreach ($cells as $template => $findings) {
			foreach ($findings as $finding) {
				$expected[] = self::expected($template, ...$finding);
			}
		}

		sort($expected);
		$found = self::findings($projectType);
		self::assertContains(
			"Plain.latte:3 orisai.nette.component.noSuchComponent Control 'missing' does not exist on form 'form' (PlainControl).",
			$found,
		);
		self::assertSame($expected, $found);
	}

	/**
	 * @param list<array{int, string, string}> $cells
	 * @return list<array{int, string, string, string}>
	 */
	private static function possibly(array $cells, string $why, string $holders = ''): array
	{
		$possibly = [];
		foreach ($cells as [$line, $kind, $path]) {
			$possibly[] = [
				$line,
				self::POSSIBLY . $kind,
				$path,
				($holders === '' ? '' : sprintf(self::kind($kind)[4], $holders) . ' ') . $why,
			];
		}

		return $possibly;
	}

	/**
	 * @param list<array{int, string, string}> $cells
	 * @return list<array{int, string, string}>
	 */
	private static function relabelled(array $cells, string $kind): array
	{
		$relabelled = [];
		foreach ($cells as [$line, , $path]) {
			$relabelled[] = [$line, $kind, $path];
		}

		return $relabelled;
	}

	/**
	 * @param list<array{int, string, string}> $cells
	 * @return list<array{int, string, string}>
	 */
	private static function without(array $cells, int $line): array
	{
		return array_values(array_filter($cells, static fn (array $cell): bool => $cell[0] !== $line));
	}

	/**
	 * @param list<string> $subclasses
	 */
	private static function formsOf(string $family, array $subclasses): string
	{
		$classes = [];
		foreach ($subclasses as $subclass) {
			$classes[] = $family . $subclass;
		}

		return (count($classes) === 1 ? 'the form of ' : 'the forms of ') . implode(', ', $classes);
	}

	/**
	 * @return value-of<self::KINDS>
	 */
	private static function kind(string $kind): array
	{
		$entry = self::KINDS[$kind] ?? null;
		self::assertNotNull($entry);

		return $entry;
	}

	private static function expected(
		string $template,
		int $line,
		string $kind,
		string $path,
		?string $tip = null
	): string
	{
		$possibly = strpos($kind, self::POSSIBLY) === 0;
		[$certainIdentifier, $possiblyIdentifier, $message, $claims] = self::kind(
			$possibly ? substr($kind, strlen(self::POSSIBLY)) : $kind,
		);
		$renderers = self::RENDERERS[$template] ?? null;
		self::assertNotNull($renderers);
		if ($kind === self::POSSIBLY . self::NO_FORM) {
			$renderers = 'AbstractMixed0, AbstractMixed1, AbstractMixedBase';
		}

		return sprintf('%s.latte:%d %s ', $template, $line, $possibly ? $possiblyIdentifier : $certainIdentifier)
			. sprintf($message, $path, $claims[(int) $possibly], $renderers)
			. ($tip === null ? '' : ' | ' . $tip);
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
				if (preg_match('~^orisai\.nette\.(?:latteForms|component)\.~', (string) $message['identifier']) !== 1) {
					continue;
				}

				$tip = $project->tipOf($message['file'], $message['line'], $message['message']);
				$found[] = sprintf(
					'%s:%d %s %s',
					substr($message['file'], strlen($project->path('src/'))),
					$message['line'],
					$message['identifier'],
					$message['message'],
				) . ($tip === null ? '' : ' | ' . $tip);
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
			"<?php declare(strict_types = 1);\n\n/** @orisai-nette-component-generic */ final class AppForm extends Nette\\Application\\UI\\Form\n{\n\n}\n",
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
