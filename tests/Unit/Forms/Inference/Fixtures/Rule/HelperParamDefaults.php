<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

/**
 * A public method handed the form writes defaults: an int into a text control is reported, read back as written.
 */
final class HelperParamDefaults extends Control
{

	public int $houseNumber = 0;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$address = $form->addContainer('address');
		$address->addText('house_number');
		$address->addText('street');
		$this->loadDefaultValues($form);

		return $form;
	}

	public function loadDefaultValues(AppForm $form): void
	{
		$form->setDefaults([
			'address' => [
				'house_number' => $this->houseNumber,
				'street' => 'Main',
			],
		]);
	}

}
