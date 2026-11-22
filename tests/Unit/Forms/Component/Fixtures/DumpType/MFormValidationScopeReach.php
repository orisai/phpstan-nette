<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * A scoped button reaches the handlers after its click handlers only when they may return: a redirect ends the
 * request before onSuccess and onSubmit run. In its own onClick, getValues() reads exactly its scope.
 */
final class MFormValidationScopeReach extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$name = $form->addText('name');
		$form->addText('note');
		$form->addSubmit('save');
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (SubmitButton $button): void {
			$this->getPresenter()->redirect('this');
		};
		$quick = $form->addSubmit('quick')->setValidationScope([$name]);
		$quick->onClick[] = function (SubmitButton $button): void {
			dumpType($button->getForm()->getValues()); // => Nette\Utils\ArrayHash
		};
		$form['quick']->onClick[] = function (SubmitButton $button) use ($form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string}
		};
		$form['save']->onClick[] = function () use ($form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string}
		};
		$form->onSuccess[] = function (Form $form) use ($quick): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string|null}
			if ($form['quick']->isSubmittedBy()) {
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string}
			} else {
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string}
			}

			if (!$quick->isSubmittedBy()) {
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string}
			}

			if ($form->isSubmitted() === $form['save']) {
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string}
			}
		};
		$form->onSubmit[] = function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string|null, note: string|null}
		};
		$form->onError[] = function (Form $form): void {
			dumpType($form->getUntrustedValues()); // => Nette\Utils\ArrayHash{name: string|null, note: string|null}
		};
		$form->onSuccess[] = [$this, 'processForm'];

		return $form;
	}

	public function processForm(Form $form, array $values): void
	{
		dumpType($form->getValues('array')); // => array{name: string, note?: string}
	}

}
