<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function ksort;
use function sprintf;
use function str_replace;
use function strlen;
use function substr;

// `$control['form']` in the template of an abstract control whose factory of the form is abstract (declared, required
// by an interface or a trait) and declared IComponent: the template is read as its concrete renderers, each giving what
// its factory gives, a component that is no form beside the forms.
final class AbstractRendererReadSpawnTest extends BaseTestCase
{

	private const DUMPED = 'Dumped type: ';

	private const FAMILIES = [
		'Forms' => ['abstract', ['return new AppForm();', "\$form = new AppForm();\n\t\t\$form->addText('name');\n\n\t\treturn \$form;"]],
		'Mixed' => ['abstract', ['return new AppForm();', 'return new TextInput();']],
		'Interface' => ['interface', ['return new AppForm();', 'return new TextInput();']],
		'Trait' => ['trait', ['return new AppForm();']],
		'Unextended' => ['abstract', []],
	];

	/**
	 * @return iterable<string, array{string, array<string, string>}>
	 */
	public static function dataProjectTypes(): iterable
	{
		yield 'open' => [
			'open',
			[
				'Forms.latte:1' => 'AppForm{}|AppForm{name: string}',
				'Interface.latte:1' => 'AppForm{}|Nette\\Forms\\Controls\\TextInput',
				'Mixed.latte:1' => 'AppForm{}|Nette\\Forms\\Controls\\TextInput',
				'Trait.latte:1' => 'AppForm{}',
				'Unextended.latte:1' => 'Nette\\ComponentModel\\IComponent',
			],
		];

		yield 'closed' => [
			'closed',
			[
				'Forms.latte:1' => 'AppForm{name?: string}',
				'Interface.latte:1' => 'AppForm|Nette\\Forms\\Controls\\TextInput',
				'Mixed.latte:1' => 'AppForm|Nette\\Forms\\Controls\\TextInput',
				'Trait.latte:1' => 'AppForm{}',
				'Unextended.latte:1' => 'Nette\\ComponentModel\\IComponent',
			],
		];
	}

	/**
	 * @param array<string, string> $expected
	 *
	 * @dataProvider dataProjectTypes
	 */
	public function testTheTemplateReadsWhatTheFactoriesGive(string $projectType, array $expected): void
	{
		$project = ScratchProject::create('abstract-renderer-read');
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

			$dumped = [];
			foreach ($result['messages'] as $message) {
				if ($message['identifier'] === 'phpstan.dumpType') {
					$file = str_replace($project->path('src') . '/', '', $message['file']);
					$dumped[$file . ':' . $message['line']] = substr($message['message'], strlen(self::DUMPED));
				}
			}

			ksort($dumped);
			self::assertSame($expected, $dumped);
		} finally {
			$project->cleanup();
		}
	}

	private static function seed(ScratchProject $project): void
	{
		$project->write(
			'src/AppForm.php',
			"<?php declare(strict_types = 1);\n\nfinal class AppForm extends Nette\\Application\\UI\\Form\n{\n\n}\n",
		);
		$autoload = "<?php declare(strict_types = 1);\n\nrequire_once __DIR__ . '/AppForm.php';\n";
		foreach (self::FAMILIES as $family => [$requirement, $bodies]) {
			$factory = "\tabstract protected function createComponentForm(): IComponent;\n\n";
			$header = '';
			$implements = '';
			$uses = '';
			$visibility = 'protected';
			if ($requirement === 'interface') {
				$header = sprintf(
					"interface %sHasForm\n{\n\n\tpublic function createComponentForm(): IComponent;\n\n}\n\n",
					$family,
				);
				$implements = sprintf(' implements %sHasForm', $family);
				$factory = '';
				$visibility = 'public';
			} elseif ($requirement === 'trait') {
				$header = sprintf("trait %sRequires\n{\n\n%s}\n\n", $family, $factory);
				$uses = sprintf("\tuse %sRequires;\n\n", $family);
				$factory = '';
			}

			$source = "<?php declare(strict_types = 1);\n\nuse Nette\\ComponentModel\\IComponent;\n"
				. "use Nette\\Forms\\Controls\\TextInput;\n\n" . $header
				. sprintf(
					"abstract class %sBase extends Nette\\Application\\UI\\Control%s\n{\n\n%s",
					$family,
					$implements,
					$uses,
				)
				. $factory
				. "\tpublic function formatTemplateClass(): string\n\t{\n"
				. "\t\treturn Nette\\Bridges\\ApplicationLatte\\DefaultTemplate::class;\n\t}\n\n"
				. "\tpublic function render(): void\n\t{\n\t\t\$template = \$this->getTemplate();\n"
				. sprintf("\t\t\$template->setFile(__DIR__ . '/%s.latte');\n", $family)
				. "\t\t\$template->render();\n\t}\n\n}\n";
			foreach ($bodies as $index => $body) {
				$source .= sprintf(
					"\nfinal class %s%d extends %sBase\n{\n\n\t%s function createComponentForm(): IComponent\n\t{\n\t\t%s\n\t}\n\n}\n",
					$family,
					$index,
					$family,
					$visibility,
					$body,
				);
			}

			$project->write(sprintf('src/%s.php', $family), $source);
			$project->write(sprintf('src/%s.latte', $family), "{do \\PHPStan\\dumpType(\$control['form'])}\n");
			$autoload .= sprintf("require_once __DIR__ . '/%s.php';\n", $family);
		}

		$project->write('src/autoload.php', $autoload);
	}

}
