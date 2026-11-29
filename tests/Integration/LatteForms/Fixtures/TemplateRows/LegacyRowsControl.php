<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateRows;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class LegacyRowsControl extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/LegacyRowsControl.latte');
		$this->template->render();
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});

		return $form;
	}

}
