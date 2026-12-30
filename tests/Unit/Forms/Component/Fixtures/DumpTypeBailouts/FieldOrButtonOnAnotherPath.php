<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class FieldOrButtonOnAnotherPath extends Control
{

	public function handleLocal(bool $field): void
	{
		$form = new Form();
		$inner = $form->addContainer('inner');
		if ($field) {
			$form->addText('either');
			$inner->addText('either');
		} else {
			$form->addSubmit('either');
			$inner->addSubmit('either');
		}

		dumpType($form['either']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		dumpType($form['inner-either']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		dumpType($this['form']['either']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		dumpType($this['form']['field']); // => Nette\Forms\Controls\TextInput
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('field');
		if ($this->isLinkCurrent()) {
			$form->addText('either');
		} else {
			$form->addSubmit('either');
		}

		return $form;
	}

}
