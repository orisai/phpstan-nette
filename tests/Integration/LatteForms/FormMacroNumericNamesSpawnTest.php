<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sort;
use function sprintf;
use function strlen;
use function strpos;
use function substr;

// A field named by a decimal string is an int key of every map holding names, and Nette reads an int name as its
// decimal string: a macro naming it by the int or the string finds it, one naming another number does not.
final class FormMacroNumericNamesSpawnTest extends BaseTestCase
{

	private const TEMPLATE = "{form form}\n"
		. "\t{input 1}\n"
		. "\t{input '1'}\n"
		. "\t{input '01'}\n"
		. "\t{input '2-3'}\n"
		. "\t{formContainer 2}\n"
		. "\t\t{input 3}\n"
		. "\t\t{input 4}\n"
		. "\t{/formContainer}\n"
		. "\t{input 9}\n"
		. "\t{input '9'}\n"
		. "{/form}\n";

	public function testANumericNameIsFoundByTheIntAndTheString(): void
	{
		$expected = [];
		foreach ([8 => '2.4', 10 => '9', 11 => '9'] as $line => $name) {
			$expected[] = sprintf(
				"NumericControl.latte:%d orisai.nette.latteForms.unknownControl Control '%s' does not exist on form 'form'"
					. ' (NumericControl).',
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
		$project = ScratchProject::create('form-macro-numeric-names');
		try {
			$project->write('src/NumericControl.php', "<?php declare(strict_types = 1);\n\n"
				. "final class NumericControl extends Nette\\Application\\UI\\Control\n{\n\n"
				. "\tpublic function render(): void\n\t{\n"
				. "\t\t\$this->template->setFile(__DIR__ . '/NumericControl.latte');\n"
				. "\t\t\$this->template->render();\n\t}\n\n"
				. "\tprotected function createComponentForm(): Nette\\Application\\UI\\Form\n\t{\n"
				. "\t\t\$form = new Nette\\Application\\UI\\Form();\n"
				. "\t\t\$form->addText('1');\n"
				. "\t\t\$form->addText('01');\n"
				. "\t\t\$form->addContainer('2')->addText('3');\n\n"
				. "\t\treturn \$form;\n\t}\n\n}\n");
			$project->write('src/NumericControl.latte', self::TEMPLATE);
			$project->write(
				'src/autoload.php',
				"<?php declare(strict_types = 1);\n\nrequire_once __DIR__ . '/NumericControl.php';\n",
			);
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
				if (strpos((string) $message['identifier'], 'orisai.nette.latteForms.') !== 0) {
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
