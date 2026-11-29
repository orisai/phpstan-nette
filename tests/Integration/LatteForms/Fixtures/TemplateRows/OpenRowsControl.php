<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateRows;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class OpenRowsControl extends Control
{

	private string $extra;

	public function __construct(string $extra)
	{
		$this->extra = $extra;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/OpenRowsControl.latte');
		$this->template->render();
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', function (FormContainer $row): void {
			$row->addText('name');
			$row->addText($this->extra);
		});
		$form->addDynamic('untyped', static function ($row): void {
			$row->addText('name');
		});

		return $form;
	}

}
