<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;

/** @orisai-nette-component-scope parent add form-in-tagged TextInput */
final class TaggedControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	public function render(): void
	{
		$this['form']['in']['tagged']; // possible
		$this['form']['in']['nope']; // missing
	}

}
