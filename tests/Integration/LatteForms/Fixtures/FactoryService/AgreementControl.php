<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

final class AgreementControl extends CooperationControl
{

	protected function getFormTemplateFile(): string
	{
		return __DIR__ . '/AgreementControl.latte';
	}

	protected function buildTypeFields(ServiceForm $form): void
	{
		$form->addRadioList('has_birth_number', 'Birth number', [1 => 'Yes', 2 => 'No'])->setRequired();
		$form->addText('birth_number', 'Birth number');
		if ($this->sk) {
			return;
		}

		$this->addConfirmation($form);
	}

}
