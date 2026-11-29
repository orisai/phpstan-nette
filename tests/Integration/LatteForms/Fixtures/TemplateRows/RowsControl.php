<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateRows;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class RowsControl extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/RowsControl.latte');
		$this->template->render();
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('title');
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
			$row->addSubmit('remove');
			$row->addContainer('inner')->addText('x');
			$row->addDynamic('items', static function (FormContainer $item): void {
				$item->addText('qty');
			});
		})->addSubmit('add');
		$form->addContainer('meta')->addText('note');
		$form->addSubmit('send');

		return $form;
	}

}
