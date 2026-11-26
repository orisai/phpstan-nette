<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

final class MRowFactoryFirstClassCallable extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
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
