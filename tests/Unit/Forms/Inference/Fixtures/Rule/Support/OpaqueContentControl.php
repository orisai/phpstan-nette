<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class OpaqueContentControl extends BaseOpaqueContentControl
{

	public function create(): AppForm
	{
		$form = new AppForm();
		$form->addText('title')->setRequired();
		$form->addInteger('rank');

		return $form;
	}

}
