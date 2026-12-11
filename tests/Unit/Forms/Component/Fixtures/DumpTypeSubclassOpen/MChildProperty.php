<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// A parent reading a property holding a form that only its subclasses declare (design-rulings.md 2026-12-11). Without
// a declaration PHPStan reports the read and types it as no form, so nothing of the form is answered.
abstract class MChildPropertyUndeclaredParent extends Control
{

	public function render(): void
	{
		$this->form['name']->getName(); // !! Access to an undefined property Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen\MChildPropertyUndeclaredParent::$form.
		$this->form['nope']->getName(); // !! Access to an undefined property Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassOpen\MChildPropertyUndeclaredParent::$form.
	}

}

final class MChildPropertyUndeclaredChild extends MChildPropertyUndeclaredParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

/**
 * @property Form $form
 */
abstract class MChildPropertyOneParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['name']->getName(); // !! Form component 'name' may not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MChildPropertyOneChild extends MChildPropertyOneParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

/**
 * @property Form $form
 */
abstract class MChildPropertyTwoParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['name']->getName(); // !! Form component 'name' may not exist.
		$this->form['first']->getName(); // !! Form component 'first' may not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MChildPropertyTwoFirst extends MChildPropertyTwoParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
		$this->form->addText('first');
	}

}

final class MChildPropertyTwoSecond extends MChildPropertyTwoParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
		$this->form->addText('second');
	}

}

/**
 * @property Form $form
 */
abstract class MChildPropertySomeParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['name']->getName(); // !! Form component 'name' may not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MChildPropertySomeWith extends MChildPropertySomeParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

final class MChildPropertySomeWithout extends MChildPropertySomeParent
{

}

trait MChildPropertyFormTrait
{

	protected Form $form;

}

/**
 * @property Form $form
 */
abstract class MChildPropertyTraitParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['name']->getName(); // !! Form component 'name' may not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MChildPropertyTraitChild extends MChildPropertyTraitParent
{

	use MChildPropertyFormTrait;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

/**
 * @property Form $form
 */
class MChildPropertyConcreteParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array{}
		$this->form['name']->getName(); // !! Form component 'name' does not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' does not exist.
	}

}

final class MChildPropertyConcreteChild extends MChildPropertyConcreteParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

/**
 * @property Form $form
 */
class MChildPropertyAddingParent extends Control
{

	public function render(): void
	{
		$this->form->addText('own');
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['own']->getName(); // !! Form component 'own' may not exist.
		$this->form['nope']->getName(); // !! Form component 'nope' may not exist.
	}

}

final class MChildPropertyAddingChild extends MChildPropertyAddingParent
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

}

/**
 * @property-read Form $form
 */
abstract class MChildPropertyGetterParent extends Control
{

	public function render(): void
	{
		dumpType($this->form->getValues('array')); // => array<string, mixed>
		$this->form['nope']->getName();
		dumpType($this->getForm()->getValues('array')); // => array<string, mixed>
		$this->getForm()['name']->getName();
		$this->getForm()['nope']->getName();
	}

	abstract public function getForm(): Form;

}

final class MChildPropertyGetterChild extends MChildPropertyGetterParent
{

	public function getForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
