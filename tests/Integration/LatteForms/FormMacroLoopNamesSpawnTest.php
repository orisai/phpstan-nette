<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function preg_match;
use function sort;
use function sprintf;
use function strlen;
use function substr;

/**
 * A loop over a known array adds each key on some paths and nothing else, so the form stays closed; a loop over an
 * unknown array opens it.
 */
final class FormMacroLoopNamesSpawnTest extends BaseTestCase
{

	private const TEMPLATE = "{form form}\n"
		. "\t{input presetAll}\n"
		. "\t{input export}\n"
		. "\t{input nope}\n"
		. "{/form}\n";

	private const LOOP = "\t\tforeach (\$presets as \$presetName => [\$caption, \$presetKey]) {\n"
		. "\t\t\t\$form->addButton(\$presetName, \$caption)->setHtmlAttribute('data-preset', \$presetKey);\n"
		. "\t\t}\n\n"
		. "\t\t\$form->addSubmit('export', 'Export');\n\n"
		. "\t\treturn \$form;";

	private const BUILDERS = [
		'Local' => "\$form = new Nette\\Application\\UI\\Form();\n"
			. "\t\t\$presets = [\n"
			. "\t\t\t'presetAll' => [\$this->translate('All'), 'all'],\n"
			. "\t\t\t'presetYear' => [\$this->translate('Year'), 'year'],\n"
			. "\t\t];\n"
			. self::LOOP,
		'Constant' => "\$form = new Nette\\Application\\UI\\Form();\n"
			. "\t\t\$presets = self::PRESETS;\n"
			. self::LOOP,
		'Skipped' => "\$form = new Nette\\Application\\UI\\Form();\n"
			. "\t\tforeach (self::PRESETS as \$presetName => [\$caption]) {\n"
			. "\t\t\tif (\$caption === 'Year') {\n"
			. "\t\t\t\tcontinue;\n"
			. "\t\t\t}\n\n"
			. "\t\t\t\$form->addButton(\$presetName, \$caption);\n"
			. "\t\t}\n\n"
			. "\t\t\$form->addSubmit('export', 'Export');\n\n"
			. "\t\treturn \$form;",
		'Dynamic' => "\$form = new Nette\\Application\\UI\\Form();\n"
			. "\t\t\$presets = \$this->presets;\n"
			. self::LOOP,
	];

	public function testALoopOverAKnownArrayKeepsTheFormClosed(): void
	{
		$expected = [];
		foreach (['Local', 'Constant', 'Skipped'] as $control) {
			$expected[] = sprintf(
				"%s.latte:4 orisai.nette.component.noSuchComponent Control 'nope' does not exist on form 'form' (%sControl).",
				$control,
				$control,
			);
		}

		$expected[] = 'Skipped.latte:2 orisai.nette.component.possiblyNoSuchComponent Control \'presetAll\' may not exist on'
			. ' form \'form\' (SkippedControl). | It exists on the form of SkippedControl on some paths only.'
			. ' Check it with {ifset $form[\'presetAll\']} first.';

		foreach (['presetAll' => 2, 'nope' => 4] as $name => $line) {
			$expected[] = sprintf(
				"Dynamic.latte:%d orisai.nette.component.possiblyNoSuchComponent Control '%s' may not exist on form 'form'"
					. ' (DynamicControl). | The form of DynamicControl opened by: dynamic_name.',
				$line,
				$name,
			);
		}

		sort($expected);

		self::assertSame($expected, self::findings());
	}

	/**
	 * @return list<string>
	 */
	private static function findings(): array
	{
		$project = ScratchProject::create('form-macro-loop-names');
		try {
			$autoload = "<?php declare(strict_types = 1);\n\n";
			foreach (self::BUILDERS as $control => $builder) {
				$project->write("src/$control.php", "<?php declare(strict_types = 1);\n\n"
					. "final class {$control}Control extends Nette\\Application\\UI\\Control\n{\n\n"
					. "\tprivate const PRESETS = [\n"
					. "\t\t'presetAll' => ['All', 'all'],\n"
					. "\t\t'presetYear' => ['Year', 'year'],\n"
					. "\t];\n\n"
					. "\t/** @var array<string, array{string, string}> */\n"
					. "\tpublic array \$presets = [];\n\n"
					. "\tpublic function render(): void\n\t{\n"
					. "\t\t\$this->template->setFile(__DIR__ . '/$control.latte');\n"
					. "\t\t\$this->template->render();\n\t}\n\n"
					. "\tprotected function createComponentForm(): Nette\\Application\\UI\\Form\n\t{\n\t\t$builder\n\t}\n\n"
					. "\tprivate function translate(string \$message): string\n\t{\n"
					. "\t\treturn \$message;\n\t}\n\n}\n");
				$project->write("src/$control.latte", self::TEMPLATE);
				$autoload .= "require_once __DIR__ . '/$control.php';\n";
			}

			$project->write('src/autoload.php', $autoload);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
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

}
