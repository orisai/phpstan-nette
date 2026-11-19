<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityValuesDto;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

// What the values of a form are on the installed nette/forms, as the Forms analysis types them.
final class FormValuesParityTest extends BaseTestCase
{

	public function testANullReturnTypeAppliesTheMappedType(): void
	{
		$form = $this->mappedForm();

		self::assertInstanceOf(ParityValuesDto::class, $form->getValues());
		self::assertInstanceOf(ParityValuesDto::class, $form->getValues(null));
		self::assertInstanceOf(ParityValuesDto::class, $form->getUntrustedValues(null));
	}

	public function testGetUntrustedValuesAppliesTheMappedTypeFromForms32(): void
	{
		$values = $this->mappedForm()->getUntrustedValues();

		self::assertInstanceOf(
			InstalledVersionsGuard::satisfies('nette/forms', '>=3.2') ? ParityValuesDto::class : ArrayHash::class,
			$values,
		);
	}

	private function mappedForm(): Form
	{
		$form = new Form();
		$form->setMappedType(ParityValuesDto::class);
		$form->addText('name');

		return $form;
	}

}
