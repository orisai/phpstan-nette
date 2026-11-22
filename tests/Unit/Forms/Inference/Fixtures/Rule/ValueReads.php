<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class ValueReads extends BasicFormControl
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$note = $form->addText('note');
		if ($this->flag) {
			$note->setDisabled();
		}

		$form->addText('hidden')->setOmitted();
		$quick = $form->addSubmit('quick')->setValidationScope([$form['name']]);
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (SubmitButton $button): void {
			$this->getPresenter()->redirect('this');
		};
		$form->onSuccess[] = static function (Form $form): void {
			$values = $form->getValues();
			echo $values->name;
			echo $values->note;
			echo $values->note ?? '';
			if (isset($values->note)) {
				echo $values->note;
			}

			echo $values->hidden;
			$array = $form->getValues('array');
			echo $array['name'];
			echo $array['note'];
			if (array_key_exists('note', $array)) {
				echo $array['note'];
			}

			$dto = $form->getValues(ValueReadsDto::class);
			echo $dto->name;
			echo $dto->note;
			echo $dto->hidden;
		};
		$form->onSubmit[] = function (Form $form) use ($quick): void {
			$values = $form->getValues();
			echo $values->name;
			if (!$quick->isSubmittedBy()) {
				return;
			}

			echo $values->name;
		};
		$quick->onClick[] = function (SubmitButton $button) use ($form): void {
			$dto = $form->getValues(ValueReadsDto::class);
			echo $dto->name;
			echo $dto->note;
		};

		return $form;
	}

}
