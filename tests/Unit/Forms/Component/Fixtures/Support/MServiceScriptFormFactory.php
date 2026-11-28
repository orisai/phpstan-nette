<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support;

final class MServiceScriptFormFactory
{

	public function createForNonApp(): MServiceScriptForm
	{
		$form = new MServiceScriptForm();
		$form->addProtection('expired');

		return $form;
	}

}
