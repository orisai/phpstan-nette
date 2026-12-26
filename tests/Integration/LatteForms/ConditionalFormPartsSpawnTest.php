<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_fill_keys;
use function basename;
use function count;
use function dirname;
use function implode;
use function ksort;
use function range;
use function strtr;

/**
 * Form tags and plain reads of components a form holds on some paths only: both agree on whether the component exists,
 * and the same checks silence both.
 */
final class ConditionalFormPartsSpawnTest extends BaseTestCase
{

	private const MAY = 'may not exist';

	private const MISSING = 'does not exist';

	private const CERTAINTIES = [
		'orisai.nette.component.possiblyNoSuchComponent' => self::MAY,
		'orisai.nette.component.noSuchComponent' => self::MISSING,
	];

	private const CONTROL = <<<'PHP'
<?php declare(strict_types = 1);

final class CLASS_NAME extends Nette\Application\UI\Control
{

	/** @var bool */
	public $on = false;

	/** @var list<string> */
	public $items = [];

	/** @var callable(Nette\Forms\Container): void */
	public $filler;

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
BODY

		return $form;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/CLASS_NAME.latte');
		$template->render();
	}

	public function read(): void
	{
READS
	}

}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('conditional-form-parts');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * Every tag and every plain read of `first` gives one certainty per factory.
	 */
	public function testATagAndAPlainReadGiveTheSameCertainty(): void
	{
		$reads = [
			'{input first}',
			'{label first /}',
			'{label first}x{/label}',
			'{inputError first}',
			'<input n:name="first">',
			'<label n:name="first">a</label>',
			'{$form[\'first\']->getName()}',
			'{input $form[\'first\']}',
			'{$control[\'form\'][\'first\']->getName()}',
			'{$form->getComponent(\'first\')->getName()}',
		];
		$add = '$form->addText(\'first\', \'a\');';
		$factories = [
			'Always' => [$add, null],
			'InBothBranches' => ["if (\$this->on) {\n$add\n} else {\n\$form->addSelect('first', 'a');\n}", null],
			'NotThere' => ['$form->addText(\'other\', \'a\');', self::MISSING],
			'InIf' => ["if (\$this->on) {\n$add\n}", self::MAY],
			'InLoop' => ["foreach (\$this->items as \$item) {\n$add\n}", self::MAY],
			'AfterReturn' => ["if (!\$this->on) {\nreturn \$form;\n}\n$add", self::MAY],
			'OfOtherFactory' => ["if (\$this->on) {\nreturn (new OtherFactory())->create();\n}\n$add", self::MAY],
			'ByOffset' => ["if (\$this->on) {\n\$form['first'] = new Nette\\Forms\\Controls\\TextInput('a');\n}", self::MAY],
		];
		$expected = [];
		foreach ($factories as $class => [$body, $certainty]) {
			$this->writeControl($class, $body, $reads);
			$expected[$class] = $certainty === null ? [] : array_fill_keys(range(2, count($reads) + 1), [$certainty]);
		}

		$found = $this->certainties();
		foreach ($expected as $class => $lines) {
			self::assertSame($lines, $found[$class . '.latte'] ?? [], $class);
		}
	}

	/**
	 * A check of the part itself silences a tag, by whatever provably denotes the component; any other condition does
	 * not.
	 */
	public function testOnlyACheckOfThePartSilencesATag(): void
	{
		$cases = [
			// Silenced.
			['{ifset $form[\'first\']}{input first}{/ifset}', []],
			['{if isset($form[\'first\'])}{input first}{/if}', []],
			['{if isset($form[\'first\'])}{label first /}{/if}', []],
			['{if $form->getComponent(\'first\', false) !== null}{input first}{/if}', []],
			['{if $form->getComponent(\'first\', false) instanceof Nette\Forms\Controls\TextInput}{input first}{/if}', []],
			['<p n:ifset="$form[\'first\']">{input first}</p>', []],
			['<p n:if="isset($form[\'first\'])">{input first}</p>', []],
			['<input n:ifset="$form[\'first\']" n:name="first">', []],
			['{ifset $control[\'form\'][\'first\']}{input first}{/ifset}', []],
			['{ifset $form[\'first\']}{block guarded}{input first}{/block}{/ifset}', []],
			['{if isset($form[\'first\']) && $control->on}{input first}{/if}', []],
			['{if $control->on}{ifset $form[\'first\']}{input first}{/ifset}{/if}', []],
			// Not silenced.
			['{ifset $form[\'first\']}{else}{input first}{/ifset}', [self::MAY]],
			['{ifset $form[\'first\']}{else}{$form[\'first\']->getName()}{/ifset}', [self::MAY]],
			['{ifset $form[\'other\']}{input first}{/ifset}', [self::MAY]],
			['{ifset $elsewhere[\'first\']}{input first}{/ifset}', [self::MAY]],
			['{ifset $control[\'second\'][\'first\']}{input first}{/ifset}', [self::MAY]],
			['{if $control->on}{input first}{/if}', [self::MAY]],
			['{if isset($form[\'first\']) || $control->on}{input first}{/if}', [self::MAY]],
			['{ifset $form[\'first\']}{/ifset}{input first}', [self::MAY]],
			['<p n:if="$control->on">{input first}</p>', [self::MAY]],
		];
		$expected = [];
		$lines = [];
		foreach ($cases as $index => [$line, $certainties]) {
			$lines[] = $line;
			if ($certainties !== []) {
				$expected[$index + 2] = $certainties;
			}
		}

		$this->writeControl('Checked', "\$form->addText('other');\nif (\$this->on) {\n\$form->addText('first');\n}", $lines);

		$found = $this->certainties()['Checked.latte'];
		foreach ($cases as $index => [$line]) {
			self::assertSame($expected[$index + 2] ?? [], $found[$index + 2] ?? [], $line);
		}
	}

	/**
	 * A template giving `$form` another value proves nothing by it.
	 */
	public function testACheckOfAnotherValueOfTheVariableSilencesNothing(): void
	{
		$this->writeControl('Rewritten', "if (\$this->on) {\n\$form->addText('first');\n}", [
			'{var $form = $elsewhere}',
			'{ifset $form[\'first\']}',
			'{input first}',
			'{block inside}{input first}{/block}',
			'{/ifset}',
		]);

		self::assertSame(
			[4 => [self::MAY], 5 => [self::MAY]],
			$this->certainties()['Rewritten.latte'],
		);
	}

	/**
	 * A check of a container proves of its children what every container that can be under the name holds.
	 */
	public function testACheckOfAContainerDecidesItsChildrenByItsVariants(): void
	{
		$reads = [
			'{ifset $form[\'box\']}',
			'{input $form[\'box\'][\'first\']}',
			'{$form[\'box\'][\'first\']->getName()}',
			'{$form[\'box-first\']->getName()}',
			'{input box-first}',
			'{formContainer box}{input first}{/formContainer}',
			'{/ifset}',
			'{if isset($form[\'box\'])}',
			'{input $form[\'box\'][\'first\']}',
			'{input box-first}',
			'<input n:name="box-first">',
			'{/if}',
			'<p n:ifset="$form[\'box\']">{input box-first}</p>',
			'{formContainer box}',
			'{input first}',
			'{/formContainer}',
		];
		$filled = "\$box = \$form->addContainer('box');\n\$box->addText('first');\n";
		$when = static fn (string $then, string $else = ''): string => "if (\$this->on) {\n$then\n} else {\n$else\n}";
		$factories = [
			'BoxAlways' => [$filled, null, null],
			'BoxWithItsChild' => [$when($filled), null, self::MAY],
			'BoxTwiceWithItsChild' => [
				"if (\$this->on) {\n$filled} elseif (\$this->items === []) {\n\$form->addContainer('box')->addText('first');\n}",
				null,
				self::MAY,
			],
			'BoxAlwaysChildWhen' => [
				"\$box = \$form->addContainer('box');\n" . $when('$box->addText(\'first\');'),
				self::MAY,
				null,
			],
			'BoxOnePathWithoutChild' => [$when($filled, '$form->addContainer(\'box\');'), self::MAY, null],
			'BoxOfFactories' => ["if (\$this->on) {\nreturn (new OtherFactory())->create();\n}\n$filled", self::MAY, self::MAY],
			'BoxWithoutChild' => [
				$when("\$box = \$form->addContainer('box');\n\$box->addText('other');"),
				self::MISSING,
				self::MAY,
			],
		];
		$php = <<<'PHP'
$form = $this['form'];
if (isset($form['box'])) {
$form['box']['first']->getName();
$form['box-first']->getName();
}
$box = $form->getComponent('box', false);
if ($box instanceof Nette\Forms\Container) {
$box['first']->getName();
}
PHP;
		foreach ($factories as $class => [$body]) {
			$this->writeControl($class, $body, $reads, $php);
		}

		$found = $this->certainties();
		foreach ($factories as $class => [, $child, $container]) {
			$expected = $child === null
				? []
				: array_fill_keys([3, 4, 5, 6, 7, 10, 11, 12, 14, 16], [$child]);
			if ($container !== null) {
				$expected[15] = [$container];
			}

			ksort($expected);
			self::assertSame($expected, $found[$class . '.latte'] ?? [], $class);
			self::assertCount($child === null ? 0 : 3, $found[$class . '.php'] ?? [], $class);
			foreach ($found[$class . '.php'] ?? [] as $certainties) {
				self::assertSame([$child], $certainties, $class);
			}
		}
	}

	/**
	 * @param list<string> $lines
	 */
	private function writeControl(string $class, string $body, array $lines, string $reads = ''): void
	{
		$this->project->write('src/' . $class . '.php', strtr(self::CONTROL, [
			'CLASS_NAME' => $class,
			'BODY' => $body,
			'READS' => $reads,
		]));
		$this->project->write('src/' . $class . '.latte', "{form form}\n" . implode("\n", $lines) . "\n{/form}\n");
	}

	/**
	 * @return array<string, array<int, list<string>>> file => line => the certainties of the findings on components
	 */
	private function certainties(): array
	{
		$certainties = [];
		foreach ($this->messages() as $message) {
			$certainty = self::CERTAINTIES[$message['identifier'] ?? ''] ?? null;
			if ($certainty !== null) {
				$certainties[basename($message['file'])][$message['line']][] = $certainty;
			}
		}

		foreach ($certainties as $file => $lines) {
			ksort($lines);
			$certainties[$file] = $lines;
		}

		return $certainties;
	}

	/**
	 * @return list<array{file: string, line: int, message: string, identifier: string|null}>
	 */
	private function messages(): array
	{
		$this->project->write('src/OtherFactory.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherFactory
{

	public function create(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('other');
		$form->addContainer('box');

		return $form;
	}

}

PHP);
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

		return $result['messages'];
	}

}
