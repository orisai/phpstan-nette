<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Form as BaseForm;

// A literal read in a handler or another method is certain only where the shape is complete for the object read: a
// createComponent<Name>() factory returning the form, whose later adds by other code are folded in. A form a factory
// method returns, one a constructor of the form class or of its parent adds to, one a closure captures, may hold more.

class HceParentForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addSubmit('parentSave');
		$this->addText('parentText');
	}

}

final class HceChildForm extends HceParentForm
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('childText');
		$this->addSubmit('childSave');
	}

}

final class HceInheritedForm extends HceParentForm
{

}

trait HceAddsSubmit
{

	private function addTraitSubmit(): void
	{
		$this->addSubmit('traitSave');
	}

}

final class HceTraitForm extends Form
{

	use HceAddsSubmit;

	public function __construct()
	{
		parent::__construct();
		$this->addTraitSubmit();
	}

}

final class HceHelperForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->build();
	}

	private function build(): void
	{
		$this->addSubmit('helperSave');
	}

}

final class HceStaticForm extends Form
{

	public static function create(): self
	{
		$form = new self();
		$form->addSubmit('staticSave');

		return $form;
	}

}

interface HceChildFormFactory
{

	public function create(): HceChildForm;

}

/** The consumer's shape: a factory registers its own method as the handler of a form class building itself. */
final class HceFactory
{

	private HceChildFormFactory $generated;

	public function __construct(HceChildFormFactory $generated)
	{
		$this->generated = $generated;
	}

	public function create(): HceChildForm
	{
		$form = new HceChildForm();
		$form->onSuccess[] = [$this, 'process'];
		$form->onSuccess[] = static function (HceChildForm $form): void {
			$form['childSave'];
			$form['nope'];
		};
		$form->onSuccess[] = static function () use ($form): void {
			$form['nope'];
		};

		return $form;
	}

	public function process(HceChildForm $form): void
	{
		if ($form->isSubmitted() !== $form['childSave']) {
			return;
		}

		$form['parentSave'];
		$form['parentText'];
		$form['childText'];
		$form['nope'];
	}

	public function createPlain(): BaseForm
	{
		$form = new HceChildForm();
		$form->onSuccess[] = [$this, 'processPlain'];

		return $form;
	}

	public function processPlain(BaseForm $form): void
	{
		$form['parentSave'];
		$form['nope'];
	}

	public function createInherited(): HceInheritedForm
	{
		$form = new HceInheritedForm();
		$form->onSuccess[] = [$this, 'processInherited'];

		return $form;
	}

	public function processInherited(HceInheritedForm $form): void
	{
		$form['parentSave'];
		$form['nope'];
	}

	public function createTrait(): HceTraitForm
	{
		$form = new HceTraitForm();
		$form->onSuccess[] = [$this, 'processTrait'];

		return $form;
	}

	public function processTrait(HceTraitForm $form): void
	{
		$form['traitSave'];
		$form['nope'];
	}

	public function createHelper(): HceHelperForm
	{
		$form = new HceHelperForm();
		$form->onSuccess[] = [$this, 'processHelper'];

		return $form;
	}

	public function processHelper(HceHelperForm $form): void
	{
		$form['helperSave'];
		$form['nope'];
	}

	public function createStatic(): HceStaticForm
	{
		$form = HceStaticForm::create();
		$form->onSuccess[] = [$this, 'processStatic'];

		return $form;
	}

	public function processStatic(HceStaticForm $form): void
	{
		$form['staticSave'];
		$form['nope'];
	}

	public function createGenerated(): HceChildForm
	{
		$form = $this->generated->create();
		$form->onSuccess[] = [$this, 'processGenerated'];

		return $form;
	}

	public function processGenerated(HceChildForm $form): void
	{
		$form['childSave'];
		$form['nope'];
	}

	public function attach(Control $parent): void
	{
		$form = new HceChildForm();
		$form->onSuccess[] = [$this, 'processAttached'];
		$parent->addComponent($form, 'attached');
	}

	public function processAttached(HceChildForm $form): void
	{
		$form['nope'];
	}

}

/** A factory method of a component: the form is complete for the handler, outside adds folded in. */
final class HceControl extends Control
{

	private HceFactory $factory;

	public function __construct(HceFactory $factory)
	{
		$this->factory = $factory;
	}

	protected function createComponentForm(): HceChildForm
	{
		$form = new HceChildForm();
		$form->onSuccess[] = [$this, 'processForm'];
		$form->onSuccess[] = static function () use ($form): void {
			$form['late'];
		};

		return $form;
	}

	public function processForm(HceChildForm $form): void
	{
		$form['parentSave'];
		$form['childSave'];
		$form['late'];
		$form['nope'];
	}

	public function handleLate(): void
	{
		$this['form']->addText('late');
	}

	protected function createComponentExtended(): HceChildForm
	{
		$form = $this->factory->create();
		$form->addText('extra');

		return $form;
	}

}
