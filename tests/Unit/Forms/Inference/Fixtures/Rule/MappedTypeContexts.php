<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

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

	protected function createComponentMapped(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->setMappedType(MappedDtoInt::class);
		$form->addInteger('n')->setRequired();
		$form->onSuccess[] = static function (ApplicationForm $form): void {
			$form->getValues();
			$form->getUntrustedValues(MappedDtoInt::class);
		};

		return $form;
	}

	protected function createComponentPlain(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addInteger('n')->setRequired();

		return $form;
	}

	protected function createComponentPhpdoc(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->setMappedType(MappedDtoPositive::class);
		$form->addInteger('n')->setRequired();

		return $form;
	}

	protected function createComponentOmitted(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->setMappedType(MappedDtoPair::class);
		$form->addInteger('n')->setRequired()->setDisabled();
		if ($this->flag) {
			$form->addInteger('m')->setRequired();
		}

		return $form;
	}

	protected function createComponentConditionallyDisabled(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->setMappedType(MappedDtoInt::class);
		$n = $form->addInteger('n');
		$n->setRequired();
		if ($this->flag) {
			$n->setDisabled();
		}

		return $form;
	}

}
