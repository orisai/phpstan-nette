<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\Testing\assertType;

/** A call running the validation does not tell whether the form is valid. */
final class ValidatedOnlyByAGuard
{

	public function validate(): void
	{
		$form = $this->form();
		$form->validate();
		assertType('non-empty-string|null', $form->getValues()->name);
		assertType('int|string|null', $form->getValues()->age);
		if ($form->isValid()) {
			assertType('non-empty-string', $form->getValues()->name);
			assertType('int', $form->getValues()->age);
		}
	}

	public function fireEvents(): void
	{
		$form = $this->form();
		$form->fireEvents();
		assertType('non-empty-string|null', $form->getValues()->name);
		assertType('int|string|null', $form->getValues()->age);
		if (!$form->isValid()) {
			return;
		}

		assertType('non-empty-string', $form->getValues()->name);
		assertType('int', $form->getValues()->age);
	}

	private function form(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setNullable()->setRequired();
		$form->addInteger('age')->setRequired();

		return $form;
	}

}
