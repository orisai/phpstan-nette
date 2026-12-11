<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// The rows of design-rulings.md 2026-12-08 for forms in a closed project: a read in a class of a name its subclasses
// change.
class MSubclassRowsOrderControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->addText('note');

		return $form;
	}

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array{name: string, note?: string, email?: string}
		dumpType($this['form']['name']); // => Nette\Forms\Controls\TextInput
		$this['form']['email']->getValue(); // !! Form component 'email' may not exist.
		$this['form']['nope']->getName(); // !! Form component 'nope' does not exist.
	}

}

final class MSubclassRowsExtendedOrderControl extends MSubclassRowsOrderControl
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->addText('email');

		return $form;
	}

}

abstract class MSubclassRowsAbstractControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array{name: string}
		$this['form']['nope']->getName(); // !! Form component 'nope' does not exist.
	}

}

final class MSubclassRowsConcreteControl extends MSubclassRowsAbstractControl
{

}

abstract class MSubclassRowsAbstractFactoryControl extends Control
{

	abstract protected function createComponentForm(): Form;

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array{name: string, one?: string}
	}

}

final class MSubclassRowsFactoryOne extends MSubclassRowsAbstractFactoryControl
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->addText('one');

		return $form;
	}

}

final class MSubclassRowsFactoryTwo extends MSubclassRowsAbstractFactoryControl
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

// Not read by the class hierarchy index (design-rulings.md 2026-12-11): the rows answer as without it.
$evaluated = 'namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed;'
	. ' final class MSubclassRowsEvaluated extends MSubclassRowsAbstractControl {}';
eval($evaluated);
