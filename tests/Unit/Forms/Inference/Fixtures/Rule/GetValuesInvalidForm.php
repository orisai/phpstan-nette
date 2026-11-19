<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\BaseControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class GetValuesInvalidForm extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name')->addRule(static function (BaseControl $control) use ($form): bool {
			$form->getValues();
			$form->getUntrustedValues();

			return true;
		}, 'Invalid');
		$form->onError[] = static function (ApplicationForm $form): void {
			$form->getValues();
			$form->getUntrustedValues();
		};
		$form->onValidate[] = static function (ApplicationForm $form): void {
			$form->getValues(MappedDtoGood::class);
		};
		$form->onSuccess[] = static function (ApplicationForm $form): void {
			$form->getValues();
		};
		$form->onError[] = [$this, 'failed'];
		$form->onSuccess[] = [$this, 'both'];
		$form->onError[] = [$this, 'both'];

		return $form;
	}

	public function failed(ApplicationForm $form): void
	{
		$form->getValues('array');
	}

	public function both(ApplicationForm $form): void
	{
		$form->getValues();
	}

	public function unrelated(ApplicationForm $form): void
	{
		$form->getValues();
	}

}
