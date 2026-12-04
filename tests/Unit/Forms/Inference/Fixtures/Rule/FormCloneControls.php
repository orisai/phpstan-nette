<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Form;

// A control of a form, attached to it, is cloned detached (Component::__clone(), FormCloneVendorTest): nothing throws,
// nothing is reported; its container is a forms container.
final class FormCloneControls
{

	public function attached(): void
	{
		$form = new Form();
		$form->addText('name');
		$form->addSubmit('send');
		$box = $form->addContainer('box');
		$box->addSelect('choice', null, []);
		$control = $form['name'];
		$a = clone $control;
		$b = clone $form['send'];
		$c = clone $form['box']['choice'];
		$d = clone $form->addCheckbox('agree');
		$e = clone $form->getComponent('name');
		foreach ($form->getControls() as $each) {
			$f = clone $each;
		}

		$g = clone $form['box'];
	}

	public function handed(UiForm $form): void
	{
		$form->addTextArea('note');
		$h = clone $form['note'];
		$i = clone $form->addUpload('file');
		$j = clone $form->addHidden('id');
		$k = clone $form->addRadioList('kind', null, []);
		$l = clone $form->addMultiSelect('many', null, []);
		$m = clone $form->addButton('plain');
		$n = clone $form->addImageButton('image');
	}

}
