<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

// A field read through a component whose factory is abstract (declared, required by an interface or a trait) and
// declared IComponent: certain only where every object of the class gives a form lacking it.
abstract class MAbstractFactoryFieldsForms extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
		$this['form']['nope']->getName(); // !! Cannot access offset 'nope' on Nette\ComponentModel\IComponent.
		$this['form']['name']->getName(); // !! Cannot access offset 'name' on Nette\ComponentModel\IComponent.
	}

}

final class MAbstractFactoryFieldsFormsEmpty extends MAbstractFactoryFieldsForms
{

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

final class MAbstractFactoryFieldsFormsNamed extends MAbstractFactoryFieldsForms
{

	protected function createComponentForm(): IComponent
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

abstract class MAbstractFactoryFieldsMixed extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		$this['form']['nope']->getName(); // !! Cannot access offset 'nope' on Nette\ComponentModel\IComponent.
	}

}

final class MAbstractFactoryFieldsMixedForm extends MAbstractFactoryFieldsMixed
{

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

final class MAbstractFactoryFieldsMixedText extends MAbstractFactoryFieldsMixed
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}

interface MAbstractFactoryFieldsHasForm
{

	public function createComponentForm(): IComponent;

}

abstract class MAbstractFactoryFieldsInterface extends Control implements MAbstractFactoryFieldsHasForm
{

	public function render(): void
	{
		$this['form']['nope']->getName(); // !! Cannot access offset 'nope' on Nette\ComponentModel\IComponent.
	}

}

final class MAbstractFactoryFieldsInterfaceForm extends MAbstractFactoryFieldsInterface
{

	public function createComponentForm(): IComponent
	{
		return new Form();
	}

}

trait MAbstractFactoryFieldsRequires
{

	abstract protected function createComponentForm(): IComponent;

}

abstract class MAbstractFactoryFieldsTrait extends Control
{

	use MAbstractFactoryFieldsRequires;

	public function render(): void
	{
		$this['form']['nope']->getName(); // !! Cannot access offset 'nope' on Nette\ComponentModel\IComponent.
	}

}

final class MAbstractFactoryFieldsTraitForm extends MAbstractFactoryFieldsTrait
{

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

abstract class MAbstractFactoryFieldsUnextended extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		$this['form']['nope']->getName(); // !! Cannot access offset 'nope' on Nette\ComponentModel\IComponent.
	}

}

abstract class MAbstractFactoryFieldsDeclaredForm extends Control
{

	abstract protected function createComponentForm(): Form;

	public function render(): void
	{
		$this['form']['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MAbstractFactoryFieldsDeclaredFormNamed extends MAbstractFactoryFieldsDeclaredForm
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
