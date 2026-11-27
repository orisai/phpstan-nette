<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

class OpenServiceFormFactory
{

	public function create(bool $protect = true): ServiceForm
	{
		$form = new ServiceForm();
		if ($protect) {
			$form->addProtection('expired');
		}

		return $form;
	}

}
