<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// A choice control handed an array to setDisabled() disables those items and stays in the values; one disabled with a
// flag on some paths may be missing from them.

final class MChoiceItemsDisabled extends Control
{

	private bool $own = false;

	protected function createComponentForm(): Form
	{
		$form = new Form();
		if ($this->own) {
			$disabled = [];
		} else {
			$disabled = ['user'];
		}

		$form->addRadioList('from', 'From', ['user' => 'User', 'system' => 'System'])
			->setDisabled($disabled)
			->setRequired('Choose the sender');
		$form->addMultiSelect('to', 'To', ['a' => 'A', 'b' => 'B'])
			->setDisabled(['a']);
		$form->addCheckbox('copy')
			->setDisabled($this->own);
		$form->onSuccess[] = [$this, 'onSuccess'];

		return $form;
	}

	public function onSuccess(Form $form): void
	{
		dumpType($form->getValues('array')); // => array{from: 'system'|'user', to: list<'a'|'b'>, copy?: bool}
	}

}
