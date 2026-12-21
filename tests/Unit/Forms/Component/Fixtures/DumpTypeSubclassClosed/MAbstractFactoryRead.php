<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

// A read of a component whose factory is abstract (declared, required by an interface or a trait), or which only a
// subclass declares: in a closed project what the concrete subclasses' factories give.
abstract class MAbstractFactoryReadForms extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{name?: string}
		dumpType($this->getComponent('form')); // => Nette\Application\UI\Form{name?: string}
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
		dumpType($this['form']); // => Nette\Application\UI\Form|Nette\Forms\Controls\TextInput
		if ($this['form'] instanceof Form) {
			dumpType($this['form']); // => Nette\Application\UI\Form
		}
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
		dumpType($this['form']); // => Nette\Application\UI\Form|Nette\Forms\Controls\TextInput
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
		dumpType($this['form']); // => Nette\Application\UI\Form{name?: string, …+unknown(unfollowed_call)}|Nette\Forms\Controls\TextInput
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
		dumpType($this['form']->getValues('array')); // => array{name: string}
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
		dumpType($this['form']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed\MAbstractFactoryReadOwnForm{}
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
		dumpType($this['panel']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed\MAbstractFactoryReadPanel
	}

}

final class MAbstractFactoryReadUndeclaredPanel extends MAbstractFactoryReadUndeclared
{

	protected function createComponentPanel(): MAbstractFactoryReadPanel
	{
		return new MAbstractFactoryReadPanel();
	}

}

interface MAbstractFactoryReadUnknownFactory
{

	public function create(): IComponent;

}

abstract class MAbstractFactoryReadUnknown extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\IComponent
		dumpType($this->getComponent('form')); // => Nette\ComponentModel\IComponent
		if ($this['form'] instanceof Form) {
			dumpType($this['form']); // => Nette\Application\UI\Form
		}
	}

}

final class MAbstractFactoryReadUnknownForm extends MAbstractFactoryReadUnknown
{

	protected function createComponentForm(): IComponent
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

final class MAbstractFactoryReadUnknownFactored extends MAbstractFactoryReadUnknown
{

	private MAbstractFactoryReadUnknownFactory $factory;

	public function __construct(MAbstractFactoryReadUnknownFactory $factory)
	{
		$this->factory = $factory;
	}

	protected function createComponentForm(): IComponent
	{
		return $this->factory->create();
	}

}

interface MAbstractFactoryReadContainerFactory
{

	public function create(): Container;

}

abstract class MAbstractFactoryReadContainer extends Control
{

	abstract protected function createComponentForm(): IComponent;

	public function render(): void
	{
		dumpType($this['form']); // => Nette\ComponentModel\Container
	}

}

final class MAbstractFactoryReadContainerForm extends MAbstractFactoryReadContainer
{

	protected function createComponentForm(): IComponent
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

final class MAbstractFactoryReadContainerFactored extends MAbstractFactoryReadContainer
{

	private MAbstractFactoryReadContainerFactory $factory;

	public function __construct(MAbstractFactoryReadContainerFactory $factory)
	{
		$this->factory = $factory;
	}

	protected function createComponentForm(): IComponent
	{
		return $this->factory->create();
	}

}
