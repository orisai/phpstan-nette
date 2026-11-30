<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

// The handler reads a name its form lacks before handing the form on: the read is reported where it stands, and the
// helper still receives the form (the trace does not end the path at a read it reports).
final class HandlerHelperVariations extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// The handler only hands the form on.
final class HandlerHelperHandsOnly extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// The handler reads a name its form holds before handing the form on.
final class HandlerHelperReadsHeldBeforeHanding extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$form['a']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// The handler hands the form on before reading a name its form lacks.
final class HandlerHelperHandsBeforeReadingMissing extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$this->store($form);
		$form['direct']->getValue();
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// A class that is not final.
class HandlerHelperNotFinal extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// The helper's parameter has another name than the handler's.
final class HandlerHelperOtherParameterName extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $handed): void
	{
		$handed['helper']->getValue();
	}

}

abstract class HandlerHelperBaseControl extends Control
{

}

// The control extends the application's own base control.
final class HandlerHelperOnBaseControl extends HandlerHelperBaseControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}

// The handler takes the values too.
final class HandlerHelperWithValues extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(ApplicationForm $form, array $values): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['helper']->getValue();
	}

}
