<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class ScopedControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	public function render(): void
	{
		$this['form']['in']['scoped']; // missing, traced possible
		$this['form']['in']['nope']; // missing
	}

}
