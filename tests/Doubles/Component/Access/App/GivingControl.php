<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class GivingControl extends Control
{

	private Form $kept;

	public function __construct(Form $kept)
	{
		$this->kept = $kept;
	}

	public function getForm(): Form
	{
		return $this->findForm();
	}

	private function findForm(): Form
	{
		$form = $this['form'];
		$form->setAction('');

		return $form;
	}

	public function getItems(): ItemsControl
	{
		return $this['items'];
	}

	public function getKept(): Form
	{
		return $this->kept;
	}

	public function createForm(): Form
	{
		return new Form();
	}

	/**
	 * @return list<Form>
	 */
	public function getForms(): array
	{
		return [$this['form']];
	}

	public function same(): self
	{
		return $this;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');

		return $form;
	}

	protected function createComponentItems(): ItemsControl
	{
		return new ItemsControl();
	}

}
