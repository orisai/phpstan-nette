<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Finality;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function rand;

abstract class ReadPointFinality extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		if (rand(0, 1) === 1) {
			$form->addText('x');
		}

		return $form;
	}

}

class NotOverridden extends ReadPointFinality
{

	public function local(): void
	{
		$form = $this['form'];
		$this->ensure($form);
		$form['x']->setRequired();
	}

	public function direct(): void
	{
		$this->ensure($this['form']);
		$this['form']['x']->setRequired();
	}

	protected function ensure(Form $form): void
	{
		$form->addText('x');
	}

}

class Overridden extends ReadPointFinality
{

	public function local(): void
	{
		$form = $this['form'];
		$this->ensure($form);
		$form['x']->setRequired();
	}

	public function direct(): void
	{
		$this->ensure($this['form']);
		$this['form']['x']->setRequired();
	}

	protected function ensure(Form $form): void
	{
		$form->addText('x');
	}

}

final class Overriding extends Overridden
{

	protected function ensure(Form $form): void
	{
	}

}
