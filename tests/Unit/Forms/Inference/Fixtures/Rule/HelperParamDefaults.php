<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

// A public method the builder hands the form writes defaults: the form its class's calls hand it is checked, an int
// written into a text control read back as written (the owner: "It likely works, but I'd still report it because it
// indicates field lacks validation").
final class HelperParamDefaults extends Control
{

	public int $houseNumber = 0;

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$address = $form->addContainer('address');
		$address->addText('house_number');
		$address->addText('street');
		$this->loadDefaultValues($form);

		return $form;
	}

	public function loadDefaultValues(ApplicationForm $form): void
	{
		$form->setDefaults([
			'address' => [
				'house_number' => $this->houseNumber,
				'street' => 'Main',
			],
		]);
	}

}
