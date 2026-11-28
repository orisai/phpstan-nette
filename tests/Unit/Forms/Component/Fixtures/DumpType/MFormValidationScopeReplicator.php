<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/**
 * The replicator's add and remove buttons empty onSuccess in their click handler: their scope never reaches it.
 */
final class MFormValidationScopeReplicator extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$rows = $form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('label');
			$row->addSubmit('remove')->addRemoveOnClick();
		});
		$rows->addSubmit('add')->setValidationScope([])->addCreateOnClick(true);
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues('array')); // => array{name: string, rows: array<int|string, array{label: string}>}
		};
		$form->onSubmit[] = static function (Form $form): void {
			dumpType($form->getValues('array')); // => array{name?: string, rows: array<int|string, array{label: string}>}
		};

		return $form;
	}

}
