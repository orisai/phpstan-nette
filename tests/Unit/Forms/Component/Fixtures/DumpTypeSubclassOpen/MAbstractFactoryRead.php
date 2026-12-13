<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

// A read of a component whose factory is abstract (declared, required by an interface or a trait), or which only a
// subclass declares: in an open project what the declaration says, a subclass elsewhere may return any component.
abstract class MAbstractFactoryReadForms extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
		dumpType($this->getComponent('form')); // => Nette\ComponentModel\IComponent
	}

}

final class MAbstractFactoryReadFormsEmpty extends MAbstractFactoryReadForms
{

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

final class MAbstractFactoryReadFormsNamed extends MAbstractFactoryReadForms
{

	protected function createComponentForm(): IComponent
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

abstract class MAbstractFactoryReadMixed extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
	}

}

final class MAbstractFactoryReadMixedForm extends MAbstractFactoryReadMixed
{

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

final class MAbstractFactoryReadMixedText extends MAbstractFactoryReadMixed
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}

interface MAbstractFactoryReadHasForm
{

	public function createComponentForm(): IComponent;

}

abstract class MAbstractFactoryReadInterface extends Control implements MAbstractFactoryReadHasForm
{

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
	}

}

final class MAbstractFactoryReadInterfaceForm extends MAbstractFactoryReadInterface
{

	public function createComponentForm(): IComponent
	{
		return new Form();
	}

}

final class MAbstractFactoryReadInterfaceText extends MAbstractFactoryReadInterface
{

	public function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}

trait MAbstractFactoryReadRequires
{

	abstract protected function createComponentForm(): IComponent;

}

abstract class MAbstractFactoryReadTrait extends Control
{

	use MAbstractFactoryReadRequires;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
	}

}

final class MAbstractFactoryReadTraitForm extends MAbstractFactoryReadTrait
{

	protected function createComponentForm(): IComponent
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

final class MAbstractFactoryReadTraitText extends MAbstractFactoryReadTrait
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}

abstract class MAbstractFactoryReadUnextended extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
	}

}

abstract class MAbstractFactoryReadDeclaredForm extends Control
{

	abstract protected function createComponentForm(): Form;

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array<string, mixed>
	}

}

final class MAbstractFactoryReadDeclaredFormNamed extends MAbstractFactoryReadDeclaredForm
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

class MAbstractFactoryReadOwnForm extends Form
{

}

abstract class MAbstractFactoryReadDeclaredBase extends Control
{

	abstract protected function createComponentForm(): Form;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form
	}

}

final class MAbstractFactoryReadDeclaredOwn extends MAbstractFactoryReadDeclaredBase
{

	protected function createComponentForm(): Form
	{
		return new MAbstractFactoryReadOwnForm();
	}

}

class MAbstractFactoryReadPanel extends Control
{

}

abstract class MAbstractFactoryReadUndeclared extends Control
{

	public function render(): void
	{
		dumpType($this['panel']); // => mixed~null
	}

}

final class MAbstractFactoryReadUndeclaredPanel extends MAbstractFactoryReadUndeclared
{

	protected function createComponentPanel(): MAbstractFactoryReadPanel
	{
		return new MAbstractFactoryReadPanel();
	}

}
