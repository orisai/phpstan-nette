<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// The subclass rows for forms in an open project: a read in a class of a name its subclasses change.
/** @orisai-nette-component-scope subclass remove form-note */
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
		dumpType($this['form']->getValues('array')); // => array{name: string, note?: string}
		dumpType($this['form']['name']); // => Nette\Forms\Controls\TextInput
		$this['form']['email']->getValue(); // !! Form component 'email' does not exist.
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
		dumpType($this['form']->getValues('array')); // => array{name: string, ...<string, mixed>}
		$this['form']['nope']->getName(); // !! Form component 'nope' may not exist.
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
		dumpType($this['form']->getValues('array')); // => array<string, mixed>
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

/** A protected property holding a form: a concrete class reads as it writes the property, an abstract one as extended by code the project does not see. */
class MSubclassRowsHolderControl extends Control
{

	protected Form $held;

	protected Form $touched;

	public function __construct()
	{
		$this->held = new Form();
		$this->held->addText('name');
		$this->touched = new Form();
		$this->touched->addText('name');
	}

	public function render(): void
	{
		dumpType($this->held->getValues('array')); // => array{name: string}
		dumpType($this->touched->getValues('array')); // => array{name: string}
	}

}

final class MSubclassRowsHolderExtendedControl extends MSubclassRowsHolderControl
{

	public function handleTouch(): void
	{
		$this->touched->addText('extra');
	}

}

abstract class MSubclassRowsAbstractHolderControl extends Control
{

	protected Form $held;

	public function __construct()
	{
		$this->held = new Form();
		$this->held->addText('name');
	}

	public function render(): void
	{
		dumpType($this->held->getValues('array')); // => array{name: string, ...<string, mixed>}
	}

}

final class MSubclassRowsConcreteHolderControl extends MSubclassRowsAbstractHolderControl
{

	public function handleRead(): void
	{
		$this->getName();
	}

}
