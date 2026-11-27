<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

final class ServiceFormFactory
{

	public function createForm(): ServiceForm
	{
		$form = new ServiceForm();
		$form->addProtection('expired');

		return $form;
	}

}
