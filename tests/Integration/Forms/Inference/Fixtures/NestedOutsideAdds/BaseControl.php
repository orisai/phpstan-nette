<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;

class BaseControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	protected function container(): Container
	{
		return $this['form']['in'];
	}

	public function render(): void
	{
		$this['form']['in']['sub']; // possible
		$this['form']['in']['subGetter']; // possible
		$this['form']['in']['nope']; // missing
	}

}
