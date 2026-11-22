<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * A control disabled on some paths only may drop out of the values.
 */
final class MFormConditionallyDisabled extends BasicFormControl
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$n = $form->addText('n');
		if ($this->flag) {
			$n->setDisabled();
		}

		$m = $form->addText('m');
		if ($this->flag) {
			$m->setOmitted(false);
		}

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{n: string|null, m: string}

		return $form;
	}

}
