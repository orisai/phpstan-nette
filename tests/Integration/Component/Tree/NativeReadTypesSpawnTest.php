<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_column;
use function array_unique;
use function array_values;
use function basename;
use function explode;
use function in_array;
use function strpos;
use function substr_count;

/**
 * The class the component tree or the form's shape proves for a read is its type, never its native type, which is what
 * PHP guarantees by the declarations alone.
 */
final class NativeReadTypesSpawnTest extends BaseTestCase
{

	private const CONTROL = <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\MultiSelectBox;

final class Reads extends Nette\Application\UI\Control
{

	public function assigned(): void
	{
		/** @var MultiSelectBox $read */
		$read = $this['form']['users'];
		$read->getName();
	}

	public function returned(): IComponent
	{
		/** @var MultiSelectBox */
		return $this['form']['users'];
	}

	public function copied(): void
	{
		$users = $this['form']['users'];
		/** @var MultiSelectBox $read */
		$read = $users;
		$read->getName();
	}

	public function named(): void
	{
		$named = $this['form']['users'];
		/** @var MultiSelectBox $named */
		$named->getName();
	}

	public function local(): void
	{
		$form = new Form();
		$form->addSelect('users');
		/** @var MultiSelectBox $read */
		$read = $form['users'];
		$read->getName();
	}

	public function joined(): void
	{
		/** @var MultiSelectBox $read */
		$read = $this->getComponent('form-users');
		$read->getName();
	}

	public function chained(): void
	{
		/** @var MultiSelectBox $read */
		$read = $this->getComponent('form')->getComponent('users');
		$read->getName();
	}

	public function checked(): void
	{
		if ($this->offsetExists('form')) {
			/** @var MultiSelectBox $read */
			$read = $this['form'];
			$read->getName();
		}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('users');

		return $form;
	}

}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('native-read-types');
		$this->project->write('src/Reads.php', self::CONTROL);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{bool|null}>
	 */
	public function provideOrders(): iterable
	{
		yield 'PHPStan alone' => [null];
		yield 'the native type first' => [true];
		yield 'the type first' => [false];
	}

	/**
	 * @dataProvider provideOrders
	 */
	public function testAWrongTagIsReportedAlikeHoweverTheReadIsWritten(?bool $nativeFirst): void
	{
		$found = [];
		foreach ($this->messages($nativeFirst) as $message) {
			if (strpos((string) $message['identifier'], 'varTag.') === 0) {
				$found[] = $message['identifier'];
			}
		}

		self::assertCount(substr_count(self::CONTROL, '@var'), $found);
		self::assertSame(['varTag.type'], array_values(array_unique($found)));
	}

	public function testAReadHasTheTracedClassAsItsTypeOnly(): void
	{
		$types = $this->types(false);
		self::assertSame($types, $this->types(true));

		$form = Form::class . '{users: int|string|null}';
		$users = SelectBox::class;
		$component = IComponent::class;
		$expected = [
			'$this[\'form\']' => $form . ' | ' . $component,
			'$this[\'form\'][\'users\']' => $users . ' | mixed',
			'$users' => $users . ' | mixed',
			'$form[\'users\']' => $users . ' | ' . $component,
			'$this->getComponent(\'form-users\')' => $users . ' | ' . $component . '|null',
			'$this->getComponent(\'form\')' => $form . ' | ' . $component . '|null',
			'$this->getComponent(\'form\')->getComponent(\'users\')' => $users . ' | *ERROR*',
		];
		foreach ($expected as $expression => $type) {
			self::assertSame([$type], $types[$expression] ?? null, $expression);
		}
	}

	/**
	 * Expressions the forms trace of receivers no native declaration gives, which decline their native type.
	 */
	public function testAnExpressionOfAnUndeclaredReceiverKeepsItsTracedType(): void
	{
		$this->project->write('src/Undeclared.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;

final class Undeclared extends Control
{

	/**
	 * @return Nette\Forms\Form
	 */
	public function make()
	{
		$form = new Form();
		$form->addText('name');
		$form->addSubmit('send');

		return $form;
	}

	/**
	 * @param self $other
	 * @return list<mixed>
	 */
	public function read(string $key, $other): array
	{
		$form = $this->make();
		$control = $form['name'];
		$values = $form->getValues('array');

		return [
			$form,
			$form->getValues(),
			$control->getValue(),
			isset($form['name']),
			$form['name'] ?? null,
			$values[$key],
			$this->make()->getValues(),
			$this->make()['name'],
			$other->make()['name'],
		];
	}

	/**
	 * @param SubmitButton $button
	 */
	public function clicked($button): void
	{
		$button->getForm();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSubmit('send')->onClick[] = [$this, 'clicked'];

		return $form;
	}

}

PHP);
		$this->project->write('src/script.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @var Undeclared $control */
$control = $GLOBALS['control'];

$form = $control->make();
$form['name'];

PHP);

		self::assertSame($this->types(false), $this->types(true));
	}

	/**
	 * Reads the forms answer with the type the read has anyway: of a parameter, of an unknown child, below one.
	 */
	public function testAReadTheFormsTypeAsItIsHasTheNativeTypeOfPhp(): void
	{
		$this->project->write('src/Declined.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

abstract class Declined extends Control
{

	/**
	 * @return list<mixed>
	 */
	public function reads(Control $control, Form $given): array
	{
		return [
			$control['child'],
			$given['field'],
			$this['unknown'],
			$this['declared'],
			$this['below']['name'],
			$this['below']['missing'],
		];
	}

	abstract protected function createComponentDeclared(): TextInput;

	protected function createComponentBelow(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

PHP);

		$types = $this->types(false);
		self::assertSame($types, $this->types(true));

		$component = IComponent::class;
		$expected = [
			'$control[\'child\']' => 'mixed~null | ' . $component,
			'$given[\'field\']' => $component . ' | ' . $component,
			'$this[\'unknown\']' => 'mixed~null | ' . $component,
			'$this[\'declared\']' => TextInput::class . ' | ' . $component,
			'$this[\'below\'][\'name\']' => TextInput::class . ' | mixed',
			'$this[\'below\'][\'missing\']' => $component . ' | mixed',
		];
		foreach ($expected as $expression => $type) {
			self::assertSame([$type], $types[$expression] ?? null, $expression);
		}
	}

	/**
	 * PHPStan keeps with a read that no resolver answered it, for the type and the native type alike.
	 */
	public function testAReadAskedForItsNativeTypeKeepsItsTracedType(): void
	{
		$this->project->write('src/Rows.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCreatedWhenRead;

final class Rows
{

	public function check(): bool
	{
		$form = new Form();
		$form['rows'] = new RowsCreatedWhenRead(static function (Container $row): void {
			$row->addText('name');
		});

		$first = isset($form['rows'][0]);
		$again = isset($form['rows'][0]);

		return $first && $again;
	}

}

PHP);
		$found = [];
		foreach ($this->messages(null) as $message) {
			if (basename($message['file']) === 'Rows.php' && strpos($message['message'], 'isset()') !== false) {
				$found[$message['line']][] = $message['identifier'] . ': ' . $message['message'];
			}
		}

		$always = 'orisai.nette.component.constantExistenceCheck: Form component \'0\' in isset() always exists.';
		self::assertSame([17 => [$always], 18 => [$always]], $found);
	}

	/**
	 * A receiver whose native type has no createComponent(), asked for its children with the native types alone.
	 */
	public function testAReadBelowAReadIsAskedForItsNativeType(): void
	{
		$this->project->write('src/Below.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class Below
{

	public function read(int $i, string $name): ?IComponent
	{
		$form = new AppForm();
		$rows = $form->addDynamic('rows', static function (Container $row): void {
			$row->addText('name');
		});
		$rows->addContainer('own')->addText('x');
		$rows->getComponent($i, false)->getComponent('name');

		return $rows->getComponent('own', false)->getComponent($name);
	}

}

PHP);

		self::assertNotSame([], $this->messages(null, false));
		self::assertNotSame([], $this->messages(true, false));
	}

	/**
	 * PHPStan's own finding of a check the forms decide names the native type of the receiver.
	 */
	public function testAnExistenceCheckIsReportedOnceByNativeTypes(): void
	{
		$this->project->write('src/Checked.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCreatedWhenRead;

final class Checked
{

	public function check(): bool
	{
		$form = new AppForm();
		$form['rows'] = new RowsCreatedWhenRead(static function (Container $row): void {
			$row->addText('name');
		});

		return isset($form['rows'][0]);
	}

}

PHP);

		$messages = $this->messages(null, false);

		self::assertContains("Form component '0' in isset() always exists.", array_column($messages, 'message'));
		self::assertNotContains('isset.offset', array_column($messages, 'identifier'));
	}

	/**
	 * @return array<string, list<string>> by the expression, the distinct types it has where it is read
	 */
	private function types(bool $nativeFirst): array
	{
		$types = [];
		foreach ($this->messages($nativeFirst) as $message) {
			if ($message['identifier'] !== ReadTypesRule::IDENTIFIER) {
				continue;
			}

			[$expression, $type] = explode(' | ', $message['message'], 2);
			if (
				!in_array($type, $types[$expression] ?? [], true)
				&& !in_array($type, ['mixed | mixed', '*ERROR* | *ERROR*'], true)
			) {
				$types[$expression][] = $type;
			}
		}

		return $types;
	}

	/** The read a check narrows has the type before the check already, which does not make the check always true. */
	public function testAnOffsetExistsCheckIsNotTakenForOneThatAlwaysHolds(): void
	{
		$this->project->write('src/Checks.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class Checks extends Control
{

	public function handleCheck(string $name): void
	{
		if ($this->offsetExists($name)) {
			$this[$name]->getName();
		}

		if (!$this->offsetExists($name)) {
			return;
		}

		if ($this->offsetExists('grid')) {
			$this['grid']->getName();
		}
	}

	protected function createComponentGrid(): self
	{
		return new self();
	}

}

PHP);

		$found = [];
		foreach ($this->messages(null) as $message) {
			if (basename($message['file']) === 'Checks.php') {
				$found[] = $message['line'] . ' ' . $message['identifier'];
			}
		}

		self::assertSame(['18 orisai.nette.component.constantExistenceCheck'], $found);
	}

	/**
	 * @param bool|null $nativeFirst the order a rule before the others asks for the types in, null without the rule
	 * @return list<array{file: string, line: int, message: string, identifier: string|null}>
	 */
	private function messages(?bool $nativeFirst, bool $phpDocCertain = true): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'reportWrongPhpDocTypeInVarTag' => true,
				'treatPhpDocTypesAsCertain' => $phpDocCertain,
			],
			['src'],
			$nativeFirst === null ? [] : [
				'00.tests.readTypes' => [
					'class' => ReadTypesRule::class,
					'arguments' => [$nativeFirst],
					'tags' => ['phpstan.rules.rule'],
				],
			],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		return $result['messages'];
	}

}
