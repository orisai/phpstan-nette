<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityEnumDto;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityKind;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityNumber;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityValuesDto;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use TypeError;
use ValueError;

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

	/**
	 * @requires PHP >= 8.1
	 */
	public function testACaseValueIsConvertedToTheBackedEnumFromForms324(): void
	{
		$form = new Form();
		$form->addSelect('kind', null, ['a' => 'A', 'b' => 'B'])->setDefaultValue('a');
		$form->addSelect('number', null, [1 => 'One', 2 => 'Two'])->setDefaultValue(2);

		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.2.4')) {
			$this->expectException(TypeError::class);
		}

		$values = $form->getValues(ParityEnumDto::class);
		self::assertInstanceOf(ParityEnumDto::class, $values);
		self::assertSame(ParityKind::A, $values->kind);
		self::assertSame(ParityNumber::Two, $values->number);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAValueOutsideTheCasesFailsTheWrite(): void
	{
		$form = new Form();
		$form->addText('kind')->setDefaultValue('c');

		$this->expectException(
			InstalledVersionsGuard::satisfies('nette/forms', '~3.2.4 <3.2.10') ? ValueError::class : TypeError::class,
		);
		$form->getValues(ParityEnumDto::class);
	}

	private function mappedForm(): Form
	{
		$form = new Form();
		$form->setMappedType(ParityValuesDto::class);
		$form->addText('name');

		return $form;
	}

}
