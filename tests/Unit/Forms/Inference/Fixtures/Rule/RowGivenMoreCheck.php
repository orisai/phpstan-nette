<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class RowGivenMoreCheck extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$form['rows'][0]->addText('extra');
		isset($form['rows'][0]['extra']);
		isset($form['rows'][1]['extra']);
		isset($form['rows'][0]['nope']);

		return $form;
	}

}
