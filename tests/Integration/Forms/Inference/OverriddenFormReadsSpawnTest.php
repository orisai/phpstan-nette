<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_values;
use function basename;
use function dirname;
use function natsort;
use function sprintf;
use function strpos;

/**
 * A read of a form's child through an override of offsetGet(), the form's or of the component giving the form, is not
 * checked unless the form holds the child; the type of a component an override gives.
 */
final class OverriddenFormReadsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('overridden-form-reads');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheReadsOfAFormAreNotChecked(): void
	{
		$this->project->write('src/OwnForm.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ final class OwnForm extends Nette\Application\UI\Form
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Nette\Forms\Controls\TextInput();
	}

}

PHP);
		$this->project->write('src/Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Holder extends Nette\Application\UI\Control
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Nette\Application\UI\Form();
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('a');

		return $form;
	}

	public function reads(): void
	{
		\PHPStan\dumpType($this['form']);
		$this['form']['a']->getName();
		$this['form']['nope']->getName();
		$form = $this['form'];
		$form['nope']->getName();
		isset($form['nope']);
		$this->getComponent('form')['nope']->getName();
		\PHPStan\dumpType($form->getComponent('nope', false));
		\PHPStan\dumpType($this->getComponent('form')->getComponent('nope', false));
		try {
			$this['form']['nope']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}

PHP);
		$this->project->write('src/Builder.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Builder
{

	public function build(bool $flag): void
	{
		$form = new OwnForm();
		$form->addText('a');
		$form->addContainer('box')->addText('in');
		if ($flag) {
			$form->addText('some');
		}

		$form['a']->getName();
		$form['box']['in']->getName();
		$form['nope']->getName();
		$form['some']->getName();
		$form['box']['nope']->getName();
		$form->getComponent('nope')->getName();
		$form->getComponent('box')['nope']->getName();
		isset($form['box']['nope']);
		isset($form['nope']);
	}

}

PHP);
		$this->project->write('src/Fancy.php', <<<'PHP'
<?php declare(strict_types = 1);

class Fancy extends Nette\Application\UI\Control
{

}

PHP);
		$this->project->write('src/Declaring.php', <<<'PHP'
<?php declare(strict_types = 1);

class Declaring extends Nette\Application\UI\Control
{

	/** @param mixed $name */
	public function offsetGet($name): Fancy
	{
		return new Fancy();
	}

	protected function createComponentSame(): Narrowed
	{
		return new Narrowed();
	}

	protected function createComponentOther(): Nette\Application\UI\Form
	{
		return new Nette\Application\UI\Form();
	}

	public function reads(): void
	{
		\PHPStan\dumpType($this['same']);
		\PHPStan\dumpType($this['other']);
		\PHPStan\dumpType($this['missing']);
	}

}

PHP);
		$this->project->write('src/Narrowed.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Narrowed extends Fancy
{

}

PHP);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php'],
				'scanDirectories' => ['src'],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$given = " of Nette\\%s is read from a component given by %s::offsetGet(), which overrides the component model's: the"
			. ' read is not checked.';
		$own = " of OwnForm is read through OwnForm::offsetGet(), which overrides the component model's: the read is not checked.";
		self::assertSame([
			"Builder.php:17 orisai.nette.component.childReadOpaque Component 'nope'" . $own,
			"Builder.php:18 orisai.nette.component.childReadOpaque Component 'some'" . $own,
			"Builder.php:19 orisai.nette.component.childReadOpaque Component 'nope'" . sprintf(
				$given,
				'Forms\Container',
				'OwnForm',
			),
			"Builder.php:20 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			"Builder.php:21 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			"Builder.php:23 orisai.nette.component.constantExistenceCheck Form component 'nope' in isset() never exists.",
			'Declaring.php:24 phpstan.dumpType Dumped type: Narrowed',
			'Declaring.php:25 phpstan.dumpType Dumped type: Fancy',
			"Declaring.php:26 orisai.nette.component.childReadOpaque Component 'missing' of Declaring is read through"
				. " Declaring::offsetGet(), which overrides the component model's: the read is not checked.",
			'Declaring.php:26 phpstan.dumpType Dumped type: Fancy',
			'Holder.php:22 phpstan.dumpType Dumped type: Nette\Application\UI\Form{a: string}',
			"Holder.php:24 orisai.nette.component.childReadOpaque Component 'nope'" . sprintf(
				$given,
				'Application\UI\Form',
				'Holder',
			),
			"Holder.php:26 orisai.nette.component.childReadOpaque Component 'nope'" . sprintf(
				$given,
				'Application\UI\Form',
				'Holder',
			),
			"Holder.php:28 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Holder.php:29 phpstan.dumpType Dumped type: Nette\ComponentModel\IComponent|null',
			'Holder.php:30 phpstan.dumpType Dumped type: null',
			"Holder.php:32 orisai.nette.component.childReadOpaque Component 'nope'" . sprintf(
				$given,
				'Application\UI\Form',
				'Holder',
			),
		], self::findings($result['messages']));
	}

	public function testTheReadsTheAddsOfOtherFilesDecide(): void
	{
		$controls = '<?php declare(strict_types = 1);';
		foreach (['Plain' => '', 'Wide' => <<<'PHP'
	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Nette\Application\UI\Form();
	}
PHP] as $class => $override) {
			$controls .= "\n\nfinal class $class extends Nette\\Application\\UI\\Control\n{\n" . $override . <<<'PHP'

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('a');

		return $form;
	}

	public function reads(): void
	{
		$this['form']['wired']->getName();
		$this['form']['nope']->getName();
		try {
			$this['form']['wired']->getName();
			$this['form']['nope']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}
PHP;
		}

		$this->project->write('src/Controls.php', $controls . "\n");
		$this->project->write('src/Wiring.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Wiring
{

	public function wire(Plain $plain, Wide $wide): void
	{
		$plain->getComponent('form')->addText('wired');
		$wide->getComponent('form')->addText('wired');
	}

}

PHP);
		$this->project->write('src/Reader.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Reader
{

	public function read(Plain $plain, Wide $wide): void
	{
		$plain['form']['wired']->getName();
		$wide['form']['wired']->getName();
		$wide['form']['nope']->getName();
		$wide['form']['a']->getName();
		$form = $wide['form'];
		$form['wired']->getName();
		$wide->getComponent('form')['wired']->getName();
		try {
			$wide['form']['wired']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}

PHP);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'open',
				'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php'],
				'scanDirectories' => ['src'],
				'orisai' => ['nette' => ['component' => ['scopes' => ['traceOutside' => true]]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$given = ' of Nette\\Application\\UI\\Form is read from a component given by Wide::offsetGet(), which overrides the'
			. " component model's: the read is not checked.";
		self::assertSame([
			"Controls.php:16 orisai.nette.component.possiblyNoSuchComponent Form component 'wired' may not exist.",
			"Controls.php:17 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			"Controls.php:20 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			"Controls.php:45 orisai.nette.component.childReadOpaque Component 'wired'" . $given,
			"Controls.php:46 orisai.nette.component.childReadOpaque Component 'nope'" . $given,
			"Controls.php:49 orisai.nette.component.childReadOpaque Component 'nope'" . $given,
			"Reader.php:8 orisai.nette.component.possiblyNoSuchComponent Form component 'wired' may not exist.",
			"Reader.php:9 orisai.nette.component.childReadOpaque Component 'wired'" . $given,
			"Reader.php:10 orisai.nette.component.childReadOpaque Component 'nope'" . $given,
			"Reader.php:13 orisai.nette.component.childReadOpaque Component 'wired'" . $given,
			"Reader.php:14 orisai.nette.component.possiblyNoSuchComponent Form component 'wired' may not exist.",
		], self::findings($result['messages']));
	}

	public function testAFormAnOverrideOfASubclassMayGive(): void
	{
		$this->project->write('src/Extended.php', <<<'PHP'
<?php declare(strict_types = 1);

class Extended extends Nette\Application\UI\Control
{

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('a');
		$form->addContainer('box')->addText('in');
		if (rand(0, 1) === 1) {
			$form->addText('some');
		}

		return $form;
	}

	public function reads(): void
	{
		$this['form']['a']->getName();
		$this['form']['nope']->getName();
		$this['form']['some']->getName();
		$this['form']['wired']->getName();
		$this['form']['box']['nope']->getName();
		$this['form']['a b']->getName();
		$form = $this['form'];
		if (rand(0, 1) === 1) { $form['nope']->getName(); }
		$form->getComponent('nope')->getName();
		isset($form['nope']);
		$this->getComponent('form')['nope']->getName();
		\PHPStan\dumpType($form->getComponent('nope', false));
		try {
			$this['form']['nope']->getName();
			$this['form']['wired']->getName();
			$this['form']['box']['nope']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}

final class Extending extends Extended
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Nette\Application\UI\Form();
	}

}

function wire(Extended $extended): void
{
	$extended->getComponent('form')->addText('wired');
}

PHP);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php'],
				'scanDirectories' => ['src'],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		self::assertSame(
			'The form may be another one: the subclass Extending overrides offsetGet(). Check it with isset() or'
				. ' getComponent($name, false) first.',
			$this->project->tipOf(
				$this->project->path('src/Extended.php'),
				24,
				"Form component 'nope' may not exist.",
			),
		);
		$may = " orisai.nette.component.possiblyNoSuchComponent Form component '%s' may not exist.";
		self::assertSame([
			'Extended.php:21' . sprintf($may, 'nope'),
			'Extended.php:22' . sprintf($may, 'some'),
			'Extended.php:23' . sprintf($may, 'wired'),
			'Extended.php:24' . sprintf($may, 'nope'),
			'Extended.php:25' . sprintf($may, 'a b'),
			'Extended.php:27' . sprintf($may, 'nope'),
			'Extended.php:28' . sprintf($may, 'nope'),
			"Extended.php:30 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Extended.php:31 phpstan.dumpType Dumped type: Nette\ComponentModel\IComponent|null',
		], self::findings($result['messages']));
	}

	/**
	 * @param list<array{file: string, line: int, message: string, identifier: string|null}> $messages
	 * @return list<string>
	 */
	private static function findings(array $messages): array
	{
		$findings = [];
		foreach ($messages as $message) {
			$identifier = (string) $message['identifier'];
			if ($identifier !== 'phpstan.dumpType' && strpos($identifier, 'orisai.') !== 0) {
				continue;
			}

			$findings[] = sprintf(
				'%s:%d %s %s',
				basename($message['file']),
				$message['line'],
				$identifier,
				$message['message'],
			);
		}

		natsort($findings);

		return array_values($findings);
	}

}
