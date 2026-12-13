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

// A form the trace proves empty - every statement creating it read, its constructor included, nothing adding a component
// and no unread call receiving it before the render - is a closed shape: a macro naming anything on it does not exist.
// An empty interior the trace did not see into (a container an unread factory creates, a form handed to an unread call,
// a constructor calling what the trace does not read) is open, a name it lacks possibly missing with the reason. A name
// inside a {formContainer} the form lacks is the container reference's finding alone, as PHPStan reports only the outer
// offset of a nested access on an array shape.
final class FormMacroEmptyFormSpawnTest extends BaseTestCase
{

	private const TEMPLATE = "{form form}\n"
		. "\t{input x}\n"
		. "\t{formContainer box}{input x}{/formContainer}\n"
		. "{/form}\n";

	private const BUILDERS = [
		'New' => 'return new EmptyForm();',
		'Bare' => 'return new Nette\\Application\\UI\\Form();',
		'Constructor' => 'return new ConfiguredForm();',
		'Helper' => "\$form = new EmptyForm();\n\t\t\$this->configure(\$form);\n\n\t\treturn \$form;",
		'Generated' => 'return $this->generated->create();',
		'EmptyBox' => "\$form = new EmptyForm();\n\t\t\$form->addComponent(\$this->generatedBox->create(), 'box');\n\n\t\treturn \$form;",
		'UnreadBox' => "\$form = new EmptyForm();\n\t\t\$form->addComponent(\$this->box->create(), 'box');\n\n\t\treturn \$form;",
		'UnreadCall' => "\$form = new EmptyForm();\n\t\t\$this->decorator->decorate(\$form);\n\n\t\treturn \$form;",
		'UnreadConstructor' => 'return new DynamicForm($this->method);',
	];

	public function testAProvenEmptyFormIsClosedAndAnUnseenInteriorIsOpen(): void
	{
		$expected = [];
		foreach (['New', 'Bare', 'Constructor', 'Helper', 'Generated'] as $control) {
			$expected[] = self::absent($control, 2, 'x');
			$expected[] = self::absent($control, 3, 'box');
		}

		$expected[] = self::absent('EmptyBox', 2, 'x');
		$expected[] = self::absent('EmptyBox', 3, 'box.x');
		$expected[] = self::absent('UnreadBox', 2, 'x');
		$expected[] = self::possibly('UnreadBox', 3, 'box.x', 'unresolved_origin');
		foreach (['UnreadCall', 'UnreadConstructor'] as $control) {
			$expected[] = self::possibly($control, 2, 'x', 'unfollowed_call');
			$expected[] = self::possibly($control, 3, 'box', 'unfollowed_call');
		}

		sort($expected);

		self::assertSame($expected, self::findings());
	}

	private static function absent(string $control, int $line, string $path): string
	{
		return sprintf(
			"%s.latte:%d orisai.nette.latteForms.unknownControl Control '%s' does not exist on form 'form' (%sControl).",
			$control,
			$line,
			$path,
			$control,
		);
	}

	private static function possibly(string $control, int $line, string $path, string $reason): string
	{
		return sprintf(
			"%s.latte:%d orisai.nette.latteForms.possiblyUnknownControl Control '%s' may not exist on form 'form' (%sControl)."
				. ' | The form of %sControl opened by: %s.',
			$control,
			$line,
			$path,
			$control,
			$control,
			$reason,
		);
	}

	/**
	 * @return list<string>
	 */
	private static function findings(): array
	{
		$project = ScratchProject::create('form-macro-empty');
		try {
			$project->write('src/Forms.php', "<?php declare(strict_types = 1);\n\n"
				. "final class EmptyForm extends Nette\\Application\\UI\\Form\n{\n\n}\n\n"
				. "final class ConfiguredForm extends Nette\\Application\\UI\\Form\n{\n\n"
				. "\tpublic function __construct()\n\t{\n\t\tparent::__construct();\n\t\t\$this->setMethod('post');\n\t}\n\n}\n\n"
				. "final class DynamicForm extends Nette\\Application\\UI\\Form\n{\n\n"
				. "\tpublic function __construct(string \$method)\n\t{\n\t\tparent::__construct();\n\t\t\$this->\$method();\n\t}\n\n}\n\n"
				. "interface GeneratedFormFactory\n{\n\n\tpublic function create(): EmptyForm;\n\n}\n\n"
				. "interface GeneratedBoxFactory\n{\n\n\tpublic function create(): Nette\\Forms\\Container;\n\n}\n\n"
				. "interface BoxFactory\n{\n\n\tpublic function create(): Nette\\Forms\\Container;\n\n}\n\n"
				. "final class TextBoxFactory implements BoxFactory\n{\n\n"
				. "\tpublic function create(): Nette\\Forms\\Container\n\t{\n\t\t\$box = new Nette\\Forms\\Container();\n"
				. "\t\t\$box->addText('x');\n\n\t\treturn \$box;\n\t}\n\n}\n\n"
				. "interface FormDecorator\n{\n\n\tpublic function decorate(Nette\\Forms\\Form \$form): void;\n\n}\n");
			$autoload = "<?php declare(strict_types = 1);\n\nrequire_once __DIR__ . '/Forms.php';\n";
			foreach (self::BUILDERS as $control => $builder) {
				$project->write("src/$control.php", "<?php declare(strict_types = 1);\n\n"
					. "final class {$control}Control extends Nette\\Application\\UI\\Control\n{\n\n"
					. "\tpublic GeneratedFormFactory \$generated;\n\n"
					. "\tpublic GeneratedBoxFactory \$generatedBox;\n\n"
					. "\tpublic BoxFactory \$box;\n\n"
					. "\tpublic FormDecorator \$decorator;\n\n"
					. "\tpublic string \$method = 'setMethod';\n\n"
					. "\tpublic function render(): void\n\t{\n"
					. "\t\t\$this->template->setFile(__DIR__ . '/$control.latte');\n"
					. "\t\t\$this->template->render();\n\t}\n\n"
					. "\tprotected function createComponentForm(): Nette\\Application\\UI\\Form\n\t{\n\t\t$builder\n\t}\n\n"
					. "\tprivate function configure(Nette\\Application\\UI\\Form \$form): void\n\t{\n"
					. "\t\t\$form->setMethod('post');\n\t}\n\n}\n");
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
