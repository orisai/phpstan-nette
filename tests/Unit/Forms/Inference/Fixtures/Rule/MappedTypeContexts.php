<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class MappedTypeContexts extends Presenter
{

	public bool $flag = false;

	public function actionDefault(): void
	{
		$this['mapped']->getValues();
		$this['mapped']->getValues('array');
		$this['plain']->getValues(MappedDtoInt::class);
		$this['plain']->getUntrustedValues(MappedDtoInt::class);
	}

	protected function createComponentMapped(): AppForm
	{
		$form = new AppForm();
		$form->setMappedType(MappedDtoInt::class);
		$form->addInteger('n')->setRequired();
		$form->onSuccess[] = static function (AppForm $form): void {
			$form->getValues();
			$form->getUntrustedValues(MappedDtoInt::class);
		};

		return $form;
	}

	protected function createComponentPlain(): AppForm
	{
		$form = new AppForm();
		$form->addInteger('n')->setRequired();

		return $form;
	}

	protected function createComponentPhpdoc(): AppForm
	{
		$form = new AppForm();
		$form->setMappedType(MappedDtoPositive::class);
		$form->addInteger('n')->setRequired();

		return $form;
	}

	protected function createComponentOmitted(): AppForm
	{
		$form = new AppForm();
		$form->setMappedType(MappedDtoPair::class);
		$form->addInteger('n')->setRequired()->setDisabled();
		if ($this->flag) {
			$form->addInteger('m')->setRequired();
		}

		return $form;
	}

	protected function createComponentConditionallyDisabled(): AppForm
	{
		$form = new AppForm();
		$form->setMappedType(MappedDtoInt::class);
		$n = $form->addInteger('n');
		$n->setRequired();
		if ($this->flag) {
			$n->setDisabled();
		}

		return $form;
	}

}
