<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

final class MRowFactoryFirstClassCallable extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', $this->fillRow(...));

		return $form;
	}

	public function fillRow(FormContainer $row): void
	{
		$row->addText('x');
	}

	public function values(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{rows: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{...<mixed>}>, ...<mixed>}
	}

}
