<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * setDefaults() and setValues() with a literal array write each control it names: a text control reads the value back
 * as written until a submission replaces it.
 */
final class MFormSetDefaultsReadBackAsWritten extends BaseFormControl
{

	public string $label = '';

	protected function createComponentDefaults(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('count');
		$form->addText('label');
		$form->addSelect('size', null, [1 => 'S']);
		$address = $form->addContainer('address');
		$address->addText('zip');
		$form->setDefaults(['count' => 5, 'label' => $this->label, 'size' => 1, 'address' => ['zip' => 12345]]);
		$form->addText('code')->setDefaultValue($this->code());

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{count: 5|string, label: string, size: 1|null, code: int|string, address: Nette\Utils\ArrayHash{zip: 12345|string}}

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{count: string, label: string, size: 1|null, code: string, address: Nette\Utils\ArrayHash{zip: string}}
		};

		return $form;
	}

	private function code(): int
	{
		return 7;
	}

}
