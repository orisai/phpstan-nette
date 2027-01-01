<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_column;
use function array_fill_keys;
use function array_map;
use function basename;
use function count;
use function dirname;
use function explode;
use function implode;
use function ksort;
use function range;
use function strpos;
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
			$this->writeControl($class, $body, self::apart($reads));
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
			['{if $form->getComponent(\'first\', false) instanceof Nette\Forms\Controls\TextInput}{block typed}{input first}{/block}{/if}', []],
			['<p n:if="$form->getComponent(\'first\', false) instanceof \Nette\Forms\Control">{block attribute}{input first}{/block}</p>', []],
			// Not silenced.
			['{ifset $form[\'first\']}{else}{input first}{/ifset}', [self::MAY]],
			['{ifset $form[\'first\']}{else}{$form[\'first\']->getName()}{/ifset}', [self::MAY]],
			['{ifset $form[\'other\']}{input first}{/ifset}', [self::MAY]],
			['{ifset $elsewhere[\'first\']}{input first}{/ifset}', [self::MAY]],
			['{ifset $control[\'second\'][\'first\']}{input first}{/ifset}', [self::MAY]],
			['{if $control->on}{input first}{/if}', [self::MAY]],
			['{if isset($form[\'first\']) || $control->on}{input first}{/if}', [self::MAY]],
			['{ifset $form[\'first\']}{/ifset}{input first}', [self::MAY]],
			['{if $form->getComponent(\'other\', false) instanceof Nette\Forms\Control}{block another}{input first}{/block}{/if}', [self::MAY]],
			['{if $form->getComponent(\'first\', false) instanceof Nette\Forms\Control}{else}{block otherwise}{input first}{/block}{/if}', [self::MAY]],
			// The read of the condition, not the tag.
			['{if $form[\'first\'] instanceof Nette\Forms\Control}{block read}{input first}{/block}{/if}', [self::MAY]],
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

		$this->writeControl(
			'Checked',
			"\$form->addText('other');\nif (\$this->on) {\n\$form->addText('first');\n}",
			self::apart($lines),
		);

		$found = $this->certainties()['Checked.latte'];
		foreach ($cases as $index => [$line]) {
			self::assertSame($expected[$index + 2] ?? [], $found[$index + 2] ?? [], $line);
		}
	}

	/**
	 * A check proves the control by each expression denoting it: of the container open at the tag, of a row of the key
	 * the tag names, of a joined name's container, of a presenter in its template.
	 */
	public function testEachExpressionOfTheControlProvesIt(): void
	{
		$body = implode("\n", [
			'$form = new Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm();',
			'$opt = $form->addContainer(\'opt\');',
			'$form->addText(\'other\');',
			'if ($this->on) { $opt->addText(\'inner\'); $form->addContainer(\'box\')->addText(\'first\'); }',
			'$form->addDynamic(\'rows\', function (Nette\Forms\Container $row): void {',
			'$row->addText(\'name\');',
			'if ($this->on) { $row->addText(\'sometimes\'); }',
			'});',
		]);
		$row = '{foreach $form[\'rows\']->getContainers() as $id => $row}';
		$cases = [
			['{formContainer opt}{input inner}{/formContainer}', [self::MAY]],
			['{formContainer opt}{ifset $formContainer[\'inner\']}{input inner}{/ifset}{/formContainer}', []],
			['{formContainer opt}{if isset($formContainer[\'inner\'])}{block deep}{input inner}{/block}{/if}{/formContainer}', []],
			['{formContainer opt}{ifset $formContainer[\'other\']}{input inner}{/ifset}{/formContainer}', [self::MAY]],
			['{ifset $formContainer[\'inner\']}{input opt-inner}{/ifset}', [self::MAY]],
			['{$form[\'box-first\']->getName()}', [self::MAY]],
			['{ifset $form[\'box\']}{$form[\'box-first\']->getName()}{/ifset}', []],
			["$row{input \"rows-{\$id}-sometimes\"}{/foreach}", [self::MAY]],
			["$row{ifset \$form['rows'][\$id]['sometimes']}{input \"rows-{\$id}-sometimes\"}{/ifset}{/foreach}", []],
			["$row{ifset \$form['rows'][\$control->on]['sometimes']}{input \"rows-{\$id}-sometimes\"}{/ifset}{/foreach}", [self::MAY]],
		];
		$this->writeControl('Denoting', $body, self::apart(array_column($cases, 0)));
		$this->project->write('src/DenotingPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class DenotingPresenter extends Nette\Application\UI\Presenter
{

	/** @var bool */
	public $on = false;

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/DenotingPresenter.latte');
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		if ($this->on) {
			$form->addText('first');
		}

		return $form;
	}

}

PHP);
		$this->project->write('src/DenotingPresenter.latte', implode("\n", [
			'{form form}',
			'{ifset $presenter[\'form\'][\'first\']}{input first}{/ifset}',
			'{input first}',
			'{/form}',
		]));

		$found = $this->certainties();
		foreach ($cases as $index => [$line, $certainties]) {
			self::assertSame($certainties, $found['Denoting.latte'][$index + 2] ?? [], $line);
		}

		self::assertSame([3 => [self::MAY]], $found['DenotingPresenter.latte']);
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
			...self::apart(['{input $form[\'box\'][\'first\']}']),
			...self::apart(['{$form[\'box\'][\'first\']->getName()}']),
			...self::apart(['{$form[\'box-first\']->getName()}']),
			...self::apart(['{input box-first}']),
			...self::apart(['{formContainer box}{input first}{/formContainer}']),
			'{/ifset}',
			'{if isset($form[\'box\'])}',
			...self::apart(['{input $form[\'box\'][\'first\']}']),
			...self::apart(['{input box-first}']),
			...self::apart(['<input n:name="box-first">']),
			'{/if}',
			...self::apart(['<p n:ifset="$form[\'box\']">{input box-first}</p>']),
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
if (rand(0, 1) === 1) { $form['box']['first']->getName(); }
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
	 * The tip of a child some of the containers under a name lack names the methods creating those with and without it.
	 */
	public function testTheTipNamesTheContainersWithTheChild(): void
	{
		$reads = [
			'{ifset $form[\'box\']}',
			...self::apart(['{input box-first}', '{input $form[\'box\'][\'first\']}']),
			'{/ifset}',
		];
		$this->writeControl(
			'OfFactories',
			"if (\$this->on) {\nreturn (new OtherFactory())->create();\n}\n\$form->addContainer('box')->addText('first');",
			$reads,
		);
		$this->writeControl(
			'OfOnePath',
			"\$box = \$form->addContainer('box');\nforeach (\$this->items as \$item) {\n\$box->addText('first');\n}",
			$reads,
			"\$box = \$this['form']['box'];\n\$box['first']->getName();",
		);

		$tips = [];
		foreach ($this->messages() as $message) {
			if (($message['identifier'] ?? '') === 'orisai.nette.component.possiblyNoSuchComponent') {
				$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
				$tips[basename($message['file'])][] = explode("\n", (string) $tip)[0];
			}
		}

		$check = 'Check it with isset() or getComponent($name, false) first.';
		$variants = "The 'box' of OfFactories::createComponentForm() has it, the 'box' of OtherFactory::create() does not.";
		$adds = 'OfOnePath::createComponentForm() adds it to';
		self::assertSame(
			[
				'OfFactories.latte' => [
					"It exists on the form of OfFactories on some paths only. $variants Check it with {ifset \$form['box-first']} first.",
					"The form holds it on some paths only. $variants $check",
				],
				'OfOnePath.latte' => [
					"It exists on the form of OfOnePath on some paths only. $adds 'box' on some paths only."
						. ' Check it with {ifset $form[\'box-first\']} first.',
					"The form holds it on some paths only. $adds 'box' on some paths only. $check",
				],
				'OfOnePath.php' => ["The form holds it on some paths only. $adds the container on some paths only. $check"],
			],
			$tips,
		);
	}

	/**
	 * A warm run follows an edit of the condition around the add, and of the code the template variable is assigned from.
	 */
	public function testAnEditOfTheConditionChangesTheFindingOfAWarmRun(): void
	{
		$this->writeControl('Edited', "if (\$this->on) {\n\$form->addText('first');\n}", [
			'{if $shown}{if rand(0, 1) === 1}{input first}{/if}{/if}',
			'{if $shown}{$form[\'first\']->getName()}{/if}',
		]);
		$file = $this->project->path('src/Edited.php');
		$source = strtr(FileSystem::read($file), [
			'$template->render();' => "\$template->shown = \$this->on;\n\$template->render();",
			"\t/** @var bool */" => "\t/** @var bool */\n\tpublic \$other = false;\n\n\t/** @var bool */",
		]);
		$runs = [
			[$source, 2, true],
			[strtr($source, ['if ($this->on) {' => 'if ($this->other) {']), 2, false],
			[strtr(
				$source,
				['if ($this->on) {' => 'if ($this->other) {', '= $this->on;' => '= $this->other;'],
			), 2, true],
			[strtr($source, ['if ($this->on) {' => '{']), 0, false],
			[$source, 2, true],
		];
		foreach ($runs as $index => [$written, $count, $told]) {
			FileSystem::write($file, $written);
			$tips = [];
			foreach ($this->messages() as $message) {
				if (($message['identifier'] ?? '') === 'orisai.nette.component.possiblyNoSuchComponent') {
					$tips[] = $this->project->tipOf($message['file'], $message['line'], $message['message']);
				}
			}

			self::assertCount($count, $tips, 'run ' . $index);
			foreach ($tips as $tip) {
				self::assertSame(
					$told,
					strpos((string) $tip, 'The condition `$shown` around') !== false,
					"run $index: $tip",
				);
			}
		}
	}

	/**
	 * A condition of the template that reads the same as the one around the add leaves the finding and is told in its
	 * tip, with the check that proves the component.
	 */
	public function testAConditionReadingAsTheOneOfTheAddIsToldInTheTip(): void
	{
		$add = static fn (string $name): string => "\$form->addText('$name');";
		$body = implode("\n", [
			'if ($this->user->isAdmin()) {' . $add('admin') . '}',
			'if (!$this->isLocked()) {' . $add('open') . '}',
			'if ($this->feature instanceof stdClass && $this->on) {' . $add('both') . '}',
			'if ($this->on) {' . $add('on') . '} else {' . $add('off') . '}',
			'if ($this->getPresenter()->isAjax()) {' . $add('ajax') . '}',
			'$local = $this->on;',
			'if ($local) {' . $add('local') . '}',
			'foreach ($this->items as $item) { if ($this->on) {' . $add('looped') . '} }',
			'$box = $form->addContainer(\'box\');',
			'if ($this->on) { $box->addText(\'inner\'); }',
			'if ($this->isLocked()) { return $form; }',
			$add('last'),
		]);
		$cases = [
			['{if $user->isAdmin()}{input admin}{/if}', 'admin', '`$user->isAdmin()`', '{ifset $form[\'admin\']}', 'tag'],
			['{if $user->isAdmin()}{$form[\'admin\']->getName()}{/if}', 'admin', '`$user->isAdmin()`', '{ifset $form[\'admin\']}', 'read'],
			['<p n:if="$user->isAdmin()"><input n:name="admin"></p>', 'admin', '`$user->isAdmin()`', 'n:ifset="$form[\'admin\']"', 'tag'],
			['{if !$control->isLocked()}{input open}{/if}', 'open', '`!$control->isLocked()`', '{ifset $form[\'open\']}', 'tag'],
			['{if $locked}{else}{input open}{/if}', 'open', '`!$locked`', '{ifset $form[\'open\']}', 'tag'],
			['{if $control->on && $feature && $user->isAdmin()}{label both /}{/if}', 'both', '`$feature && $control->on`', '{ifset $form[\'both\']}', 'tag'],
			['{if $control->on}{input on}{/if}', 'on', '`$control->on`', '{ifset $form[\'on\']}', 'tag'],
			['{if $user->isAdmin()}{elseif $control->on}{input on}{/if}', 'on', '`$control->on`', '{ifset $form[\'on\']}', 'tag'],
			['{if $control->on}{else}{input off}{/if}', 'off', '`!$control->on`', '{ifset $form[\'off\']}', 'tag'],
			['{if $control->on}{input box-inner}{/if}', 'inner', '`$control->on`', '{ifset $form[\'box-inner\']}', 'tag', 'box'],
			['{if $control->on}{input $form[\'box\'][\'inner\']}{/if}', 'inner', '`$control->on`', '{ifset $form[\'box\'][\'inner\']}', 'read', 'box'],
			['{if !$locked}{input last}{/if}', 'last', '`!$locked`', '{ifset $form[\'last\']}', 'tag'],
			['{if $presenter->isAjax()}{input ajax}{/if}', 'ajax', '`$presenter->isAjax()`', '{ifset $form[\'ajax\']}', 'tag'],
			['{if $given}{input on}{/if}', 'on', '`$given`', '{ifset $form[\'on\']}', 'tag'],
			['{if $control->on}{$form->getComponent(\'on\')->getName()}{/if}', 'on', '`$control->on`', '{if $form->getComponent(\'on\', false)}', 'read'],
			['{if $added}{input on}{/if}', 'on', '`$added`', '{ifset $form[\'on\']}', 'tag'],
			// The tip is the usual one.
			['{if PHP_SAPI === \'cli\'}{input on}{/if}', 'on', null, '{ifset $form[\'on\']}', 'tag'],
			['{if $twice}{input on}{/if}', 'on', null, '{ifset $form[\'on\']}', 'tag'],
			['{if $negated}{input on}{/if}', 'on', null, '{ifset $form[\'on\']}', 'tag'],
			['{input admin}', 'admin', null, '{ifset $form[\'admin\']}', 'tag'],
			['{if $user->isGuest()}{input admin}{/if}', 'admin', null, '{ifset $form[\'admin\']}', 'tag'],
			['{if $user->isAdmin() || $control->on}{input admin}{/if}', 'admin', null, '{ifset $form[\'admin\']}', 'tag'],
			['{if $feature}{input both}{/if}', 'both', null, '{ifset $form[\'both\']}', 'tag'],
			['{if $local}{input local}{/if}', 'local', null, '{ifset $form[\'local\']}', 'tag'],
			['{if $control->on}{input local}{/if}', 'local', null, '{ifset $form[\'local\']}', 'tag'],
			['{if $control->on}{input looped}{/if}', 'looped', null, '{ifset $form[\'looped\']}', 'tag'],
			['{foreach [1] as $rewritten}{if $rewritten}{input on}{/if}{/foreach}', 'on', null, '{ifset $form[\'on\']}', 'tag'],
		];
		$this->writeControl(
			'Looking',
			$body,
			[...self::apart(array_column($cases, 0)), '{if $control->on}{input \'\'}{/if}'],
		);
		$this->project->write('src/Looking.php', strtr(FileSystem::read($this->project->path('src/Looking.php')), [
			"\n\t/** @var bool */" => "\n\t/** @var LookingUser */\n\tpublic \$user;\n\n\t/** @var stdClass|null */\n\tpublic \$feature;"
				. "\n\n\tpublic function isLocked(): bool\n\t{\n\t\treturn \$this->on;\n\t}\n\n\t/** @var bool */",
			'$template->render();' => '$template->user = $this->user;' . "\n" . '$template->feature = $this->feature;' . "\n"
				. '$template->locked = $this->isLocked();' . "\n" . '$template->rewritten = $this->on;' . "\n"
				. '$local = $this->on;' . "\n" . '$template->local = $local;' . "\n" . '$template->negated = !$this->on;' . "\n" . '$template->add(\'added\', $this->on);' . "\n"
				. '$template->twice = $this->on;' . "\n" . 'if ($this->isLocked()) { $template->twice = $this->isLocked(); }' . "\n"
				. '$template->render(null, [\'given\' => $this->on]);',
		]));
		$this->project->write(
			'src/LookingUser.php',
			"<?php declare(strict_types = 1);\n\nfinal class LookingUser\n{\n\n\t/** @var bool */\n\tpublic \$admin = false;\n\n"
				. "\tpublic function isAdmin(): bool\n\t{\n\t\treturn \$this->admin;\n\t}\n\n"
				. "\tpublic function isGuest(): bool\n\t{\n\t\treturn !\$this->admin;\n\t}\n\n}\n",
		);

		$tips = [];
		foreach ($this->messages() as $message) {
			if (
				basename($message['file']) === 'Looking.latte'
				&& ($message['identifier'] ?? '') === 'orisai.nette.component.possiblyNoSuchComponent'
			) {
				$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
				$tips[$message['line']] = explode("\n", (string) $tip)[0];
			}
		}

		$method = 'Looking::createComponentForm()';
		foreach ($cases as $index => $case) {
			[$line, $name, $condition, $check, $construct] = $case;
			$tip = $construct === 'tag'
				? 'It exists on the form of Looking on some paths only.'
				: 'The form holds it on some paths only.';
			$tip .= isset($case[5]) ? " $method adds it to '{$case[5]}' on some paths only." : '';
			$tip .= $condition === null
				? " Check it with $check first."
				: " The condition $condition around " . ($construct === 'tag' ? 'this tag' : 'it') . " reads the same as the one that adds '$name' in $method,"
					. " but it is evaluated again and may give another result. Check the control instead: $check.";
			self::assertSame($tip, $tips[$index + 2] ?? null, $line);
		}
	}

	/**
	 * Each line in a branch of its own, so that no read of one proves the component to the next.
	 *
	 * @param list<string> $lines
	 * @return list<string>
	 */
	private static function apart(array $lines): array
	{
		return array_map(static fn (string $line): string => '{if rand(0, 1) === 1}' . $line . '{/if}', $lines);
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
