<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\BaseControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function assert;

final class GetValuesInvalidForm extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->addRule(static function (BaseControl $control) use ($form): bool {
			$form->getValues();
			$form->getUntrustedValues();
			if (!$form->hasErrors()) {
				$form->getValues();
			}

			return true;
		}, 'Invalid');
		$form->onError[] = static function (AppForm $form): void {
			$form->getValues();
			$form->getUntrustedValues();
			if (!$form->hasErrors()) {
				$form->getValues();
			}
		};
		$form->onValidate[] = static function (AppForm $form): void {
			$form->getValues(MappedDtoGood::class);
			if ($form->isValid()) {
				$form->getValues();
			}

			if ($form->hasErrors()) {
				$form->getValues();
			}

			if ($form['name']->hasErrors()) {
				return;
			}

			$form->getValues();
			if ($form->hasErrors()) {
				return;
			}

			$form->getValues();
		};
		$form->onSuccess[] = static function (AppForm $form): void {
			$form->getValues();
		};
		$form->onError[] = [$this, 'failed'];
		$form->onSuccess[] = [$this, 'both'];
		$form->onError[] = [$this, 'both'];
		$form->addSubmit('validate')->addRule([$this, 'validator'], 'Invalid');
		$form->addText('first')->addRule($this->validator(...), 'Invalid');

		return $form;
	}

	public function failed(AppForm $form): void
	{
		$form->getValues('array');
	}

	public function both(AppForm $form): void
	{
		$form->getValues();
	}

	public function unrelated(AppForm $form): void
	{
		$form->getValues();
	}

	public function validator(BaseControl $control): bool
	{
		$form = $control->getForm();
		assert($form !== null);
		$form->getValues();

		return true;
	}

}
