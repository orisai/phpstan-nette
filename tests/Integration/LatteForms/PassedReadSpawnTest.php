<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function count;
use function array_merge;
use function basename;
use function dirname;
use function explode;
use function implode;
use function range;
use function in_array;
use function str_replace;
use function str_repeat;
use function strpos;
use function strtr;
use function substr;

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

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$box = $form->addContainer('box');
		$bag = $form->addContainer('bag');
BODY

		return $form;
	}

	protected function createComponentSecond(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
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
# after both branches
{if $control->on}
!{input @}
{else}
!{$form['@']->getName()}
{/if}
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
$form['@']->getName();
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

	private function assertCases(string $cases, string $before = '', string $after = ''): void
	{
		$template = '';
		$cases = self::casesOf($cases);
		foreach ($cases as $lines) {
			$template .= $before . implode("\n", $lines) . "\n" . $after;
		}

		$this->write('Paths', count($cases), '', $template);
		$this->assertFindings('Paths.latte');
	}

	/**
	 * @return list<non-empty-list<string>> the label and the lines of each case
	 */
	private static function casesOf(string $cases): array
	{
		$found = [];
		foreach (explode("\n", $cases) as $line) {
			if (strpos($line, '# ') === 0) {
				$found[] = [];
			}

			$index = count($found) - 1;
			$found[$index][] = str_replace(['# ', '@'], ['// ', "c$index"], $line);
		}

		return $found;
	}

	private function write(string $class, int $components, string $methods, string $template): void
	{
		$body = [];
		foreach (range(0, $components - 1) as $index) {
			foreach (['$form', '$box', '$bag'] as $container) {
				$body[] = "if (\$this->on) {\n{$container}->addText('c$index');\n}";
			}

			$body[] = "if (\$this->on) {\n\$form->addContainer('maybec$index')->addText('inner');\n}";
		}

		foreach (['.php' => strtr(self::CONTROL, [
			'CLASS_NAME' => $class,
			'BODY' => implode("\n", $body),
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
