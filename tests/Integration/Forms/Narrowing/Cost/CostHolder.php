<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class CostHolder extends Control
{

	private Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('held');
	}

	public function render(): void
	{
		echo $this->read() . $this->readAgain();
		$this->readBuilt();
	}

	private function read(): string
	{
		return $this->form['held']->getValue() . $this->form->getValues()->held;
	}

	private function readAgain(): string
	{
		return $this->form->getValues()->held;
	}

	private function readBuilt(): void
	{
		$form = $this->build();
		$form['built']->setRequired();
	}

	private function build(): Form
	{
		$form = new Form();
		$form->addText('built');

		return $form;
	}

}
