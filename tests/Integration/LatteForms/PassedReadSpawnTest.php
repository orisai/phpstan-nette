<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_merge;
use function basename;
use function count;
use function dirname;
use function explode;
use function implode;
use function in_array;
use function range;
use function str_repeat;
use function str_replace;
use function strpos;
use function strtr;
use function substr;
use function trim;

/**
 * A read that throws for a missing component is reported, the reads every path to which passes it are not. In the
 * cases `@` is a component the form holds on some paths only and `!` starts a line with one finding.
 */
final class PassedReadSpawnTest extends BaseTestCase
{

	private const MAY = 'orisai.nette.component.possiblyNoSuchComponent';

	private const MISSING = 'orisai.nette.component.noSuchComponent';

	private const CONTROL = <<<'PHP'
<?php declare(strict_types = 1);

final class CLASS_NAME extends Nette\Application\UI\Control
{

	/** @var bool */
	public $on = false;

	/** @var list<string> */
	public $items = [];

	public function __construct()
	{
COMPONENTS
	}

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm();
		$box = $form->addContainer('box');
		$bag = $form->addContainer('bag');
BODY

		return $form;
	}

	protected function createComponentSecond(): Nette\Application\UI\Form
	{
		$form = new Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm();
		$box = $form->addContainer('box');
		$bag = $form->addContainer('bag');
BODY

		return $form;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/CLASS_NAME.latte');
		$template->render();
	}

	private function takes(Nette\Forms\Container $container): void
	{
		$container->setMappedType('x');
	}

METHODS
}

PHP;

	private const ROWS = <<<'PHP'
if ($this->on) {
	$rows = $form->addDynamic('NAME', function (Nette\Forms\Container $row): void {
		$row->addHidden('id');
		$row->addText('value');
		$row->addSubmit('removeNode');
		if ($this->on) {
			$row->addText('sometimes');
		}
	}, 1);
	$rows->addSubmit('addNode');
}
PHP;

	private const COMPONENT = <<<'PHP'
if ($this->on) {
	$maybe = new Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm();
	if ($this->items === []) {
		$maybe->addText('NAME');
	}

	$this->addComponent($maybe, 'maybeNAME');
}
PHP;

	private ScratchProject $project;

	/** @var array<string, array<int, string>> */
	private array $expected = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('passed-read');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * The paths of a template inside one form.
	 */
	public function testATemplateAfterARead(): void
	{
		$this->assertCases(<<<'CASES'
# each tag after a plain read
!{$form['@']->getName()}
{input @}
{label @ /}
{label @}a{/label}
{inputError @}
<input n:name="@">
{$form['@']->getName()}
{input $form['@']}
# a plain read after a tag
!{input @}
{$form['@']->getName()}
{input $form['@']}
# a tag after n:name
!<input n:name="@">
{inputError @}
# a tag after a short label
!{label @ /}
{input @}
# a tag after a label
!{label @}a{/label}
{input @}
# a tag after an error
!{inputError @}
{input @}
# getComponent()
!{$form->getComponent('@')->getName()}
{input @}
{$form['@']->getName()}
# offsetGet()
!{$form->offsetGet('@')->getName()}
{input @}
{$form['@']->getName()}
# several kinds on one line
!<label n:name="@">a</label><input n:name="@">{inputError @}{input @}
# one branch
{if $control->on}
!{input @}
{/if}
!{input @}
{input @}
# the other branch
{if $control->on}
!{input @}
{else}
!{input @}
{/if}
# the same condition again
{if $control->on}
!{input @}
{/if}
{if $control->on}
!{input @}
{/if}
# after both branches
{if $control->on}
!{input @}
{else}
!{$form['@']->getName()}
{/if}
{input @}
# after branches reading in different ways
{if $control->on}
!{$form->getComponent('@')->getName()}
{else}
!{$form['@']->getName()}
{/if}
{$form->getComponent('@')->getName()}
{input @}
# inside a branch
!{input @}
{if $control->on}
{input @}
{else}
{$form['@']->getName()}
{/if}
# the condition
!{if $form['@']->isDisabled()}
{input @}
{else}
{$form['@']->getName()}
{/if}
{input @}
# a try
{try}
!{input @}
{$form['@']->getName()}
{/try}
!{input @}
# the source of a loop
!{foreach $form['@']->getRules() as $rule}
{input @}
{/foreach}
{input @}
# the body of a loop
{foreach $control->items as $item}
!{input @}
{input @}
{/foreach}
!{input @}
# and
!{if $control->on && $form['@']->isDisabled()}
{input @}
{/if}
!{input @}
# or
!{if $control->on || $form['@']->isDisabled()}
!{input @}
{else}
{input @}
{/if}
# a branch of a ternary
!{$control->on ? $form['@']->getName() : ''}
!{input @}
# the condition of a ternary
!{$form['@']->isDisabled() ? 'a' : 'b'}
{input @}
# the right of a coalesce
!{$control->items[0] ?? $form['@']->getName()}
!{input @}
# the left of a coalesce
{var $value = $form['@'] ?? null}
!{input @}
# isset()
{var $has = isset($form['@'])}
!{input @}
# ifset
{ifset $form['@']}{/ifset}
!{input @}
# getComponent() that does not throw
{var $has = $form->getComponent('@', false)}
!{input @}
# inside ifset
{ifset $form['@']}
{input @}
{/ifset}
!{input @}
{input @}
# another value of the variable
!{$form['@']->getName()}
{var $form = $control['second']}
!{$form['@']->getName()}
# another name
!{input @}
!{input more@}
# a removal
!{input @}
{do $form->removeComponent($form['@'])}
!{input @}
# a name that is no constant
{foreach $control->items as $name}
{$form[$name]->getName()}
!{input @}
{/foreach}
# a constant name in a variable
{var $name = '@'}
!{$form[$name]->getName()}
{input @}
# the renderer
!{$control['form']['@']->getName()}
{input @}
# a block
!{input @}
{block b@}
!{input @}
{input @}
{/block}
{input @}
CASES, '{form form}', '{/form}');
	}

	/**
	 * A tag passes its component of the form or the container open around it only.
	 */
	public function testATemplateOfSeveralForms(): void
	{
		$this->assertCases(<<<'CASES'
# the same form again
{form form}
!{input @}
{/form}
{form form}
{input @}
{/form}
# another form
{form form}
!{input @}
{/form}
{form second}
!{input @}
{/form}
# another form by n:name
{form form}
!{input @}
{/form}
<form n:name="second">
!{input @}
{input @}
</form>
# a form after a plain read
{form form}
!{$form['@']->getName()}
{/form}
{form second}
!{input @}
{/form}
# a loop over a form
{foreach [1, 2] as $i}
{form form}
!{input @}
{/form}
{/foreach}
# a container
{form form}
{formContainer box}
!{input @}
{input @}
{/formContainer}
{input box-@}
{/form}
# the form after its container
{form form}
{formContainer box}
!{input @}
{/formContainer}
!{input @}
{/form}
# a container after its form
{form form}
!{input @}
{formContainer box}
!{input @}
{/formContainer}
{input @}
{/form}
# the variable of a container, whose reads are not checked
{form form}
{formContainer box}
{$formContainer['@']->getName()}
!{input @}
{/formContainer}
{/form}
# a form opened by a value
{var $value = $control['form']}
{form $value}
!{input @}
{input @}
{$form['@']->getName()}
{/form}
{form $control['second']}
!{input @}
{/form}
# two kinds of a container on one line
{form form}
!{formContainer maybe@}{input inner}{/formContainer}{formContainer maybe@}{input inner}{/formContainer}
{input maybe@-inner}
{/form}
# a joined name
{form form}
!{input box-@}
{$form['box']['@']->getName()}
{formContainer box}
{input @}
{/formContainer}
{/form}
# two containers
{form form}
{formContainer box}
!{input @}
{/formContainer}
{formContainer bag}
!{input @}
{/formContainer}
{/form}
# the variable of a loop as a name
{form form}
{foreach ['@', 'box'] as $name}
{input $name}
{$form[$name]->getName()}
{/foreach}
!{input @}
{/form}
# a row read by an integer key
{form form}
!{$form['rows@']->getName()}
!{$form['rows@'][0]['sometimes']->getName()}
{$form['rows@']['0']['sometimes']->getName()}
{input rows@-0-sometimes}
!{input rows@-1-sometimes}
{/form}
# rows of two loops
{form form}
!{foreach $form['rows@']->getContainers() as $id => $row}
!{input "rows@-{$id}-sometimes"}
{input "rows@-{$id}-sometimes"}
{/foreach}
{foreach $form['rows@']->getContainers() as $id => $row}
!{input "rows@-{$id}-sometimes"}
{/foreach}
{/form}
# a written row key
{form form}
!{foreach $form['rows@']->getContainers() as $id => $row}
!{input "rows@-{$id}-sometimes"}
{var $id = 5}
!{input "rows@-{$id}-sometimes"}
{/foreach}
{/form}
# a form container of a row
{form form}
!{foreach $form['rows@']->getContainers() as $id => $row}
{formContainer "rows@-$id"}
!{input sometimes}
{input sometimes}
{/formContainer}
{/foreach}
{/form}
CASES);
	}

	/**
	 * Past a form opened in another one `$form` is either, so a plain read and a tag prove nothing of each other.
	 */
	public function testATemplateOfNestedForms(): void
	{
		$this->assertCases(<<<'CASES'
# a form in another one
{form form}
!{input @}
{input @}
{form second}
!{input @}
{/form}
{input @}
!{$form['@']->getName()}
{/form}
CASES);
	}

	/**
	 * Past a read of a component its children are judged by what it holds.
	 */
	public function testAPassedContainerIsJudgedByItsContents(): void
	{
		$this->assertCases(<<<'CASES'
# rows
{form form}
!{foreach $form['rows@']->getContainers() as $id => $row}
{input "rows@-{$id}-id"}
<input n:name="rows@-{$id}-value">
!{input "rows@-{$id}-nope"}
!{input "rows@-{$id}-sometimes"}
{input "rows@-{$id}-sometimes"}
{/foreach}
<button n:name="rows@-addNode">a</button>
{/form}
# a button of the rows
{form form}
!<button n:name="rows@-addNode">a</button>
<button n:name="rows@-addNode">a</button>
{input rows@-addNode}
{/form}
# rows in a container
{form form}
!{formContainer rows@}
{foreach $formContainer->getContainers() as $id => $row}
{input "$id-value"}
{/foreach}
{input addNode}
{/formContainer}
{/form}
# a container
{form form}
!{$form['maybe@']->getName()}
{input maybe@-inner}
{$form['maybe@']['inner']->getName()}
{$form['maybe@-inner']->getName()}
!{input maybe@-nope}
!{$form['maybe@']['nope']->getName()}
{/form}
# a component that is certainly missing
{form form}
!{input nope@}
!{input nope@}
!{$form['nope@']->getName()}
!{input box-nope@}
{/form}
CASES);
	}

	/**
	 * The components of the control rendering the template.
	 */
	public function testTheComponentsOfTheRenderer(): void
	{
		$this->assertCases(<<<'CASES'
# by tags
!{control maybe@}
{control maybe@}
{$control['maybe@']->getName()}
{form maybe@}
!{input @}
{input @}
{/form}
{$control['maybe@']['@']->getName()}
# by a form tag
!{form maybe@}{/form}
{form maybe@}{/form}
{control maybe@}
# by a plain read
!{$control['maybe@']->getName()}
{control maybe@}
# in a branch
{if $control->on}
!{control maybe@}
{/if}
!{control maybe@}
CASES);
	}

	/**
	 * A template that writes `$control` tells nothing of the components of its tags.
	 */
	public function testATemplateWritingTheControl(): void
	{
		$this->assertCases(<<<'CASES'
# another value
!{control maybe@}
{var $control = $elsewhere}
!{control maybe@}
CASES);
	}

	/**
	 * What the adds of other code decide at the end of the run is proven by a read as well.
	 */
	public function testAComponentOtherCodeAdds(): void
	{
		$this->assertCasesOfOtherCode(<<<'CASES'
# added by a signal
{form form}
!{input late@}
{input late@}
{if $control->on}
{input late@}
{/if}
{$form['late@']->getName()}
{/form}
# added by no code
{form form}
!{input nope@}
!{input nope@}
{/form}
# two on a line
{form form}
!{input late@}{input late@}{inputError late@}
{/form}
# a label
{form form}
!{label late@ /}
{label late@ /}
{input late@}
{/form}
# a branch
{form form}
{if $control->on}
!{input late@}
{/if}
!{input late@}
{/form}
# a plain read first
{form form}
!{$form['late@']->getName()}
{input late@}
{/form}
CASES);
	}

	/**
	 * The tags outside a form read of the one the template is rendered in.
	 */
	public function testATemplateRenderedInAForm(): void
	{
		$this->assertCasesIncluded(<<<'CASES'
# tags outside a form
!{input @}
{input @}
{if $control->on}
{inputError @}
{/if}
# a container
{formContainer box}
!{input @}
{input @}
{/formContainer}
{input box-@}
!{input @}
# a branch
{if $control->on}
!{input @}
{/if}
!{input @}
CASES);
	}

	/**
	 * The paths of PHP code.
	 */
	public function testCodeAfterARead(): void
	{
		$this->assertCasesOfCode(<<<'CASES'
# the next statements
!$form['@']->getName();
$form['@']->getName();
$form->getComponent('@')->getName();
$form->offsetGet('@')->getName();
# a call
!$form->getComponent('@')->getName();
$form['@']->getName();
# the same expression
!$both = $form['@']->getName() . $form['@']->getName();
# a form read from the class
!$this['form']['@']->getName();
$this['form']['@']->getName();
# one branch
if ($this->on) {
!$form['@']->getName();
}
!$form['@']->getName();
# after branches reading in different ways
if ($this->on) {
!	$form->getComponent('@');
} else {
!	$form['@'];
}
$form->getComponent('@');
$form['@'];
# after a branch that returns
if ($this->on) {
return;
}
!$form['@']->getName();
$form['@']->getName();
# past a branch that returns
if ($this->on) {
!$form['@']->getName();
} else {
return;
}
$form['@']->getName();
# a switch
switch ($this->items[0]) {
case 'a':
!$form['@']->getName();
break;
}
!$form['@']->getName();
# a while
while (rand() > 5) {
!$form['@']->getName();
}
!$form['@']->getName();
# a do while
do {
!$form['@']->getName();
} while (rand() > 5);
$form['@']->getName();
# a try that swallows
try {
$form['@']->getName();
$form['@']->getName();
} catch (Throwable $e) {
}
!$form['@']->getName();
# a try that throws again
try {
$form['@']->getName();
} catch (Throwable $e) {
throw $e;
}
!$form['@']->getName();
# a call declaring what it throws after a read that does not
try {
$form['@']->getName();
$form->getComponent('@')->getName();
} catch (Nette\InvalidArgumentException $e) {
!$form['@']->getName();
}
!$form['@']->getName();
# the same condition again
if ($this->items !== []) {
!$form['@']->getName();
}
if ($this->items !== []) {
$form['@']->getName();
} else {
!$form['@']->getName();
}
# a try catching another exception
try {
!$form['@']->getName();
} catch (DomainException $e) {
}
!$form['@']->getName();
# a finally
try {
!$form['@']->getName();
} finally {
!$form['@']->getName();
}
$form['@']->getName();
# getComponent() that does not throw
$form->getComponent('@', false);
!$form['@']->getName();
# getComponent() throwing by a value that is not known
$form->getComponent('@', $this->on);
!$form['@']->getName();
# isset()
$has = isset($form['@']);
!$form['@']->getName();
# empty()
$has = empty($form['@']);
!$form['@']->getName();
# a coalesce
$has = $form['@'] ?? null;
!$form['@']->getName();
# a write
$form['more@'] = new Nette\Forms\Controls\TextInput();
!$form['@']->getName();
$form['@'] = new Nette\Forms\Controls\TextInput();
$form['@']->getName();
# another value
!$form['@']->getName();
$form = $this['second'];
!$form['@']->getName();
# a removal
!$form['@']->getName();
$form->removeComponent($form['@']);
!$form['@']->getName();
# unset()
!$form['@']->getName();
unset($form['@']);
!$form['@']->getName();
# a call given the form
!$form['@']->getName();
$this->takes($form);
!$form['@']->getName();
# a closure
!$form['@']->getName();
$f = function () use ($form): void {
$form['@']->getName();
};
# a joined name
!$form['box-@']->getName();
$form['box']['@']->getName();
$form['box-@']->getName();
# two containers
!$form['box']['@']->getName();
!$form['bag']['@']->getName();
# a container and its form
!$form['box']['@']->getName();
!$form['@']->getName();
CASES);
	}

	/**
	 * What makes PHPStan forget a check of a component makes it forget a read of it, and nothing else does.
	 */
	public function testAPassedReadIsForgottenAsACheckIs(): void
	{
		$between = [
			'nothing' => ['', false],
			'a call given the form' => ['$this->takes($form);', true],
			'a call given another form' => ['$this->takes($this[\'second\']);', false],
			'a method of the form' => ['$form->setMappedType(\'x\');', false],
			'an add' => ['$form->addText(\'added\');', false],
			'a method of this class' => ['$this->render();', false],
			'a removal' => ['$form->removeComponent($form[\'other\']);', true],
			'unset()' => ['unset($form[\'other\']);', true],
			'unset() in a container' => ['unset($form[\'box\'][\'other\']);', true],
			'an offset write' => ['$form[\'added\'] = new Nette\Forms\Controls\TextInput();', false],
			'a property write' => ['$form->onSuccess = [];', false],
			'another value' => ['$form = $this[\'second\'];', true],
			'an alias given to a call' => ['$alias = $form; $this->takes($alias);', true],
			'a closure' => ['(function () use ($form): void { $form->setMappedType(\'x\'); })();', false],
		];
		$cases = '';
		foreach ($between as $label => [$code, $forgets]) {
			$read = '$form[\'@\']->getName();';
			$after = ($forgets ? '!' : '') . $read;
			$cases .= "# $label\n!$read\n$code\n$after\n"
				. "# $label, after a check\nif (!isset(\$form['@'])) {\nreturn;\n}\n$code\n$after\n";
		}

		$this->assertCasesOfCode(trim($cases));
	}

	private function assertCasesOfCode(string $cases): void
	{
		$methods = [];
		foreach (self::casesOf($cases) as $index => $lines) {
			$methods[] = "\tpublic function c$index(): void\n\t{\n\$form = \$this['form'];\n"
				. implode("\n", $lines) . "\n\t}\n";
		}

		$this->write('Code', count($methods), implode("\n", $methods), "a\n");
		$this->assertFindings('Code.php');
	}

	private function assertCasesIncluded(string $cases): void
	{
		$cases = self::casesOf($cases);
		$this->writeLines('partial.latte', implode("\n", array_merge(...$cases)));
		$this->write('Paths', count($cases), '', "{form form}\n{include 'partial.latte'}\n{/form}\n");
		$this->assertFindings('partial.latte');
	}

	/**
	 * A passed read changes neither the type nor the native type PHPStan's own rules see.
	 */
	public function testAPassedReadChangesNoTypeOfPhpstan(): void
	{
		$this->project->write('src/VarTags.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Forms\Controls\MultiSelectBox;

final class VarTags extends Nette\Application\UI\Control
{

	public function both(): void
	{
		/** @var MultiSelectBox $users */
		$users = $this['form']['users'];
		/** @var MultiSelectBox $others */
		$others = $this['other']['users'];
		$users->getName();
		$others->getName();
	}

	public function second(): void
	{
		/** @var MultiSelectBox $others */
		$others = $this['other']['users'];
		$others->getName();
	}

	public function again(): void
	{
		$first = $this['other']['users'];
		/** @var MultiSelectBox $others */
		$others = $this['other']['users'];
		$first->getName();
		$others->getName();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addMultiSelect('users');

		return $form;
	}

	protected function createComponentOther(): Form
	{
		$form = new Form();
		$form->addSelect('users');

		return $form;
	}

}

PHP);
		$found = [];
		foreach ($this->messages() as $message) {
			if ($message['identifier'] !== null && strpos($message['identifier'], 'varTag.') === 0) {
				$found[$message['line']][] = $message['identifier'] . ': ' . $message['message'];
			}
		}

		$wrong = 'varTag.type: PHPDoc tag @var with type Nette\Forms\Controls\MultiSelectBox is not subtype of type'
			. ' Nette\Forms\Controls\SelectBox.';
		self::assertSame([14 => [$wrong], 22 => [$wrong], 30 => [$wrong]], $found);
	}

	public function testAReadOfTheRenderMethodProvesNothingForTheTemplate(): void
	{
		$this->write('Paths', 1, '', "{form form}\n{input c0}\n{\$form['c0']->getName()}\n{/form}\n");
		$source = FileSystem::read($this->project->path('src/Paths.php'));
		$rendering = str_replace(
			'$template = $this->getTemplate();',
			"\$this['form']['c0']->getName();\n\t\t\$template = \$this->getTemplate();",
			$source,
		);
		self::assertNotSame($source, $rendering);
		$this->project->write('src/Paths.php', $rendering);

		$findings = $this->findings();
		self::assertCount(1, $findings['Paths.php'] ?? []);
		self::assertSame([2 => [self::MAY]], $findings['Paths.latte'] ?? []);
	}

	/** A warm run follows an edit of the read proving the later ones, and of the factory adding the component. */
	public function testAWarmRunFollowsTheEditOfTheFirstReadAndOfTheFactory(): void
	{
		$template = "{form form}\n{input c0}\n{input c0}\n{/form}\n";
		$this->write('Paths', 1, '', $template);
		$cold = $this->findings();
		self::assertSame([2 => [self::MAY]], $cold['Paths.latte'] ?? []);
		self::assertSame($cold, $this->findings());

		$this->write('Paths', 1, '', "{form form}\n{if \$control->on}{input c0}{/if}\n{input c0}\n{/form}\n");
		self::assertSame([2 => [self::MAY], 3 => [self::MAY]], $this->findings()['Paths.latte'] ?? []);

		$this->write('Paths', 1, '', $template);
		$control = $this->project->path('src/Paths.php');
		$this->project->write('src/Paths.php', str_replace(
			"if (\$this->on) {\n\$form->addText('c0');\n}",
			'',
			FileSystem::read($control),
		));
		self::assertSame(
			[2 => [self::MISSING], 3 => [self::MISSING]],
			$this->findings()['Paths.latte'] ?? [],
			'a certain finding stays at every read',
		);
	}

	private function assertCasesOfOtherCode(string $cases): void
	{
		$methods = '';
		foreach (self::casesOf($cases) as $index => $lines) {
			$methods .= "\n\tpublic function handleLate$index(): void\n\t{\n\$this['form']->addText('latec$index');\n\t}\n";
		}

		$this->assertCases($cases, '', '', $methods);
	}

	private function assertCases(string $cases, string $before = '', string $after = '', string $methods = ''): void
	{
		$template = '';
		$cases = self::casesOf($cases);
		foreach ($cases as $lines) {
			$template .= $before . implode("\n", $lines) . "\n" . $after;
		}

		$this->write('Paths', count($cases), $methods, $template);
		$this->assertFindings('Paths.latte');
	}

	/**
	 * @return list<non-empty-list<string>> the label and the lines of each case
	 */
	private static function casesOf(string $cases): array
	{
		$found = [];
		foreach (explode("\n# ", "\n" . $cases) as $index => $case) {
			if ($index > 0) {
				$found[] = explode("\n", '// ' . str_replace('@', 'c' . ($index - 1), $case));
			}
		}

		return $found;
	}

	private function write(string $class, int $components, string $methods, string $template): void
	{
		$body = [];
		$added = [];
		foreach (range(0, $components - 1) as $index) {
			foreach (['$form', '$box', '$bag'] as $container) {
				$body[] = "if (\$this->on) {\n{$container}->addText('c$index');\n}";
			}

			$body[] = "if (\$this->on) {\n\$form->addContainer('maybec$index')->addText('inner');\n}";
			$body[] = strtr(self::ROWS, ['NAME' => "rowsc$index"]);
			$added[] = strtr(self::COMPONENT, ['NAME' => "c$index"]);
		}

		foreach (['.php' => strtr(self::CONTROL, [
			'CLASS_NAME' => $class,
			'BODY' => implode("\n", $body),
			'COMPONENTS' => implode("\n", $added),
			'METHODS' => $methods,
		]), '.latte' => $template] as $extension => $source) {
			$this->writeLines($class . $extension, $source);
		}
	}

	private function writeLines(string $file, string $source): void
	{
		$lines = explode("\n", $source);
		foreach ($lines as $index => $line) {
			if (strpos($line, '!') === 0) {
				$this->expected[$file][$index + 1] = $line;
				$lines[$index] = substr($line, 1);
			}
		}

		$this->project->write('src/' . $file, implode("\n", $lines));
	}

	private function assertFindings(string $file): void
	{
		$lines = explode("\n", FileSystem::read($this->project->path('src/' . $file)));
		$findings = $this->findings()[$file] ?? [];
		$found = [];
		$expected = [];
		foreach ($lines as $index => $line) {
			$found[] = str_repeat('!', count($findings[$index + 1] ?? [])) . $line;
			$expected[] = $this->expected[$file][$index + 1] ?? $line;
		}

		self::assertSame(implode("\n", $expected), implode("\n", $found));
	}

	/**
	 * @return array<string, array<int, list<string>>> file => line => the identifiers of the findings on components
	 */
	private function findings(): array
	{
		$findings = [];
		foreach ($this->messages() as $message) {
			if (in_array($message['identifier'], [self::MAY, self::MISSING], true)) {
				$findings[basename($message['file'])][$message['line']][] = $message['identifier'];
			}
		}

		return $findings;
	}

	/**
	 * @return list<array{file: string, line: int, message: string, identifier: string|null}>
	 */
	private function messages(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [dirname(__DIR__, 3) . '/tests/autoload.php'],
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
