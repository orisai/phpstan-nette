<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/**
 * A handler declaring the BASE `Form $form` (onOk) is given the class the form is registered with,
 * so every child is the class the constructed AppForm's add* methods return, as for a handler
 * declaring `AppForm $form` (onOkDerived). A base Nette form's container stays base: the narrowing
 * applies to a strict subtype only.
 *
 * A component read (`$this['form']`) carries the form's shape; a handler parameter is narrowed to
 * the registered CLASS, not to a shape.
 */
final class ScopeFreeConcreteLabelsResolve extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$filter = $form->addContainer('filter');
		$filter->addText('note');
		$form->addSubmit('send', 'Send');
		$form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$form->onSuccess[] = [$this, 'onOk'];
		$form->onSuccess[] = [$this, 'onOkDerived'];

		return $form;
	}

	protected function createComponentDeclaredBase(): Form
	{
		$form = new AppForm();
		$form->addText('a');

		return $form;
	}

	protected function createComponentBaseForm(): Form
	{
		$form = new Form();
		$grp = $form->addContainer('grp');
		$grp->addText('b');

		return $form;
	}

	public function onOk(Form $form): void
	{
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		dumpType($form['filter']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{note: string}
		dumpType($form['send']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		dumpType($form['rep']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
	}

	public function onOkDerived(AppForm $form): void
	{
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		dumpType($form['filter']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{note: string}
		dumpType($form['send']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		dumpType($form['rep']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
	}

	public function go(): void
	{
		dumpType($this['form']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{filter: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{note: string}, rep: array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>}
		dumpType($this['form']['filter']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{note: string}
		dumpType($this['form']['send']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		dumpType($this['form']['rep']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['declaredBase']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{a: string}
		dumpType($this['baseForm']['grp']); // => Nette\Forms\Container{b: string}
	}

}
