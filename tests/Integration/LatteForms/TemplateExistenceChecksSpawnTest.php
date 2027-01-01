<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_values;
use function dirname;
use function explode;
use function natsort;
use function sprintf;
use function strpos;
use function strtr;

/**
 * An existence check of a form's child in a template is reported once where the child always or never exists for every
 * renderer, never where it may not. {form} of several renderers gives a form of no known fields, which nothing judges.
 */
final class TemplateExistenceChecksSpawnTest extends BaseTestCase
{

	private const TEMPLATE = <<<'LATTE'
{form form}
{if isset($form['send'])}a{/if}
{var $button = $form['send'] ?? null}
{ifset $form['send']}a{/ifset}
<p n:ifset="$form['send']">a</p>
{/form}
{if isset($control['form']['send'])}a{/if}
{ifset $control['form']['send']}a{/ifset}
{var $local = $control['form']}
{if isset($local['send'])}a{/if}
{form form}
{ifset $form['send']}
<p n:ifset="$form['send']">a</p>
{/ifset}
{/form}
{form form}
{if empty($form['send'])}a{/if}
{/form}
{if !empty($control['form']['send'])}a{/if}
LATTE;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-existence-checks');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{array<string, string>, list<string>}>
	 */
	public static function dataForms(): iterable
	{
		$always = [
			self::finding(2, 'in isset()', 'always'),
			self::finding(3, 'on left side of ??', 'always'),
			self::finding(4, 'in isset()', 'always'),
			self::finding(5, 'in isset()', 'always'),
			self::finding(7, 'in isset()', 'always'),
			self::finding(8, 'in isset()', 'always'),
			self::finding(10, 'in isset()', 'always'),
			self::finding(12, 'in isset()', 'always'),
			self::finding(13, 'in isset()', 'always'),
			self::finding(17, 'in empty()', 'always'),
			self::finding(19, 'in empty()', 'always'),
		];

		yield 'a field of the one renderer' => [['Widget' => "\$form->addSubmit('send');"], $always];

		yield 'a field added on some paths' => [
			['Widget' => "if (rand(0, 1) === 1) {\n\$form->addSubmit('send');\n}"],
			["13 isset.offset Offset 'send' on AppForm in isset() always exists and is not nullable."],
		];

		yield 'a field of every renderer' => [
			['Widget' => "\$form->addSubmit('send');", 'Second' => "\$form->addSubmit('send');\n\$form->addText('b');"],
			[
				"10 isset.offset Offset 'send' on AppForm in isset() always exists and is not nullable.",
				"13 isset.offset Offset 'send' on Nette\\Application\\UI\\Form in isset() always exists and is not nullable.",
			],
		];

		yield 'a field one renderer lacks' => [
			['Widget' => "\$form->addSubmit('send');", 'Second' => "\$form->addText('b');"],
			["13 isset.offset Offset 'send' on Nette\\Application\\UI\\Form in isset() always exists and is not nullable."],
		];
	}

	public function testACheckedComponentOfTheWrongKind(): void
	{
		$box = "\$form->addText('name');\nif (rand(0, 1) === 1) {\n\$form->addContainer('box')->addText('street');\n}";
		$template = <<<'LATTE'
{form form}
{ifset $form['box']}{input box}{/ifset}
{ifset $form['box']}{label box /}{input box-street}{/ifset}
{ifset $form['box']}{formContainer box}{/formContainer}{/ifset}
{ifset $form['name']}{formContainer name}{/formContainer}{/ifset}
{/form}
LATTE;
		$container = " orisai.nette.latteForms.containerAsControl Component 'box' on form 'form' is a container, not a control"
			. ' (Widget).';

		self::assertSame(
			[
				'2' . $container,
				'3' . $container,
				"5 orisai.nette.component.constantExistenceCheck Form component 'name' in isset() always exists.",
				"5 orisai.nette.latteForms.controlAsContainer Component 'name' on form 'form' is a control, not a container"
					. ' (Widget).',
			],
			$this->findingsOf(['Widget' => $box], $template),
		);
	}

	/** A replicator creates the row a template reads; what is below it is judged on the row. */
	public function testARowReadByALiteralName(): void
	{
		$rows = "\$form['rows'] = new Kdyby\\Replicator\\Container(static function (Nette\\Forms\\Container \$row): void {\n"
			. "\$row->addText('name');\n});";
		$template = <<<'LATTE'
{form form}
{input $form['rows'][0]['name']}
{$form['rows-1-name']->getName()}
{input $form['rows'][0]['nope']}
{/form}
{$control['form']['rows'][0]['name']->getName()}
LATTE;
		self::assertSame(
			["4 orisai.nette.component.noSuchComponent Form component 'nope' does not exist."],
			$this->findingsOf(['Widget' => $rows], $template),
		);
	}

	/** The check itself creates the row, a computed key and rows only added ahead are not judged. */
	public function testAnExistenceCheckOfARow(): void
	{
		$this->writeAheadRows();
		$factory = "(static function (Nette\\Forms\\Container \$row): void {\n\$row->addText('name');\n});\n";
		$template = <<<'LATTE'
{form form}
{ifset $form['rows'][0]}a{/ifset}
{if isset($form['rows'][0]['name'])}a{/if}
<p n:ifset="$form['rows'][1]">a</p>
{if empty($form['rows'][0])}a{/if}
{var $row = $form['rows'][2] ?? null}
{ifset $form['rows'][0]['nope']}a{/ifset}
{foreach [1, 2] as $i}{ifset $form['rows'][$i]}a{/ifset}{/foreach}
{ifset $form['ahead'][0]}a{/ifset}
{/form}
{ifset $control['form']['rows'][0]}a{/ifset}
LATTE;
		$finding = 'orisai.nette.component.constantExistenceCheck Form component';
		self::assertSame(
			[
				"2 $finding '0' in isset() always exists.",
				"3 $finding 'name' in isset() always exists.",
				"4 $finding '1' in isset() always exists.",
				"5 $finding '0' in empty() always exists.",
				"6 $finding '2' on left side of ?? always exists.",
				"7 $finding 'nope' in isset() never exists.",
				"11 $finding '0' in isset() always exists.",
			],
			$this->findingsOf(
				['Widget' => "\$form['rows'] = new Kdyby\\Replicator\\Container{$factory}\$form['ahead'] = new AheadRows{$factory}"],
				$template,
			),
		);
	}

	/** A tag reads a row of a replicator that creates none as PHP does: the row may not exist. */
	public function testATagNamingARowNoReadCreates(): void
	{
		$this->writeAheadRows();
		$factory = "(static function (Nette\\Forms\\Container \$row): void {\n\$row->addText('name');\n});\n";
		$lines = [
			'{$form[\'ahead\'][0][\'name\']->getName()}',
			'{input ahead-0-name}',
			'{label ahead-0-name /}',
			'<input n:name="ahead-0-name">',
			'{formContainer ahead-0}{input name}{input nope}{/formContainer}',
			'{formContainer ahead}{input 0-name}{/formContainer}',
			'{formContainer ahead}{formContainer 0}{/formContainer}{/formContainer}',
			'{ifset $form[\'ahead\'][0]}{input ahead-0-name}{/ifset}',
			'{ifset $form[\'ahead-0-name\']}{input ahead-0-name}{/ifset}',
			'{if isset($form[\'ahead\'][0])}{formContainer ahead}{formContainer 0}{/formContainer}{/formContainer}{/if}',
			'{foreach $form[\'ahead\']->getComponents() as $id => $row}{input "ahead-$id-name"}{/foreach}',
			'{input rows-0-name}',
			'{$form[\'ahead\'][0][\'name\']->getName()}{formContainer ahead}{formContainer 0}{input name}{/formContainer}{/formContainer}',
		];
		$template = "{form form}\n";
		foreach ($lines as $line) {
			$template .= "{if rand(0, 1) === 1}$line{/if}\n";
		}

		$template .= '{/form}';

		$read = 'orisai.nette.component.possiblyNoSuchComponent';
		$row = "$read Control 'ahead.0.name' may not exist on form 'form' (Widget).";
		$container = "$read Control 'ahead.0' may not exist on form 'form' (Widget).";
		self::assertSame(
			[
				"2 $read Form component '0' may not exist.",
				"3 $row",
				"4 $row",
				"5 $row",
				"6 orisai.nette.component.noSuchComponent Control 'ahead.0.nope' does not exist on form 'form' (Widget).",
				"6 $container",
				"7 $row",
				"8 $container",
				"14 $read Form component '0' may not exist.",
			],
			$this->findingsOf(
				['Widget' => "\$form['rows'] = new Kdyby\\Replicator\\Container{$factory}\$form['ahead'] = new AheadRows{$factory}"],
				$template,
			),
		);
		self::assertSame(
			'It exists on the form of Widget on some paths only. The replicator holds the rows added to it, and a tag'
				. " creates none. Iterate the rows. Check it with {ifset \$form['ahead-0-name']} first.",
			explode("\n", (string) $this->project->tipOf(
				$this->project->path('src/widget.latte'),
				3,
				"Control 'ahead.0.name' may not exist on form 'form' (Widget).",
			))[0],
		);
	}

	/**
	 * @param array<string, string> $renderers
	 * @param list<string> $expected
	 *
	 * @dataProvider dataForms
	 */
	public function testTheChecksOfATemplate(array $renderers, array $expected): void
	{
		self::assertSame($expected, $this->findingsOf($renderers, self::TEMPLATE));
	}

	private function writeAheadRows(): void
	{
		$this->project->write('src/AheadRows.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @orisai-nette-form-replicator 0
 * @orisai-nette-component-generic
 */
final class AheadRows extends Nette\Forms\Container
{

	public function __construct(callable $factory)
	{
	}

}

PHP);
	}

	/**
	 * @param array<string, string> $renderers
	 * @return list<string>
	 */
	private function findingsOf(array $renderers, string $template): array
	{
		$this->project->write(
			'src/AppForm.php',
			"<?php declare(strict_types = 1);\n\n/** @orisai-nette-component-generic */ class AppForm extends Nette\\Application\\UI\\Form\n{\n\n}\n",
		);
		foreach ($renderers as $class => $body) {
			$this->project->write('src/' . $class . '.php', strtr(<<<'PHP'
<?php declare(strict_types = 1);

final class CLASS_NAME extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		BODY

		return $form;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

}

PHP, ['CLASS_NAME' => $class, 'BODY' => $body]));
		}

		$this->project->write('src/widget.latte', $template . "\n");

		return $this->findings();
	}

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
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
			if (strpos($message['file'], '.latte') !== false && $message['identifier'] !== 'empty.notAllowed') {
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

	private static function finding(int $line, string $spelling, string $answer): string
	{
		return sprintf(
			"%d orisai.nette.component.constantExistenceCheck Form component 'send' %s %s exists.",
			$line,
			$spelling,
			$answer,
		);
	}

}
