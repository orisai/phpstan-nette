<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityEnumDto;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityForms;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityKind;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityNumber;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityValuesDto;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use TypeError;
use ValueError;
use function array_map;
use function get_class;

// What the values of a form are on the installed nette/forms, as the Forms analysis types them. The forms are run in
// Fixtures/ParityForms, outside static analysis, which would otherwise judge the very calls asserted here.
final class FormValuesParityTest extends BaseTestCase
{

	public function testTheMappedTypeAppliesToANullReturnTypeAndToGetUntrustedValuesFromForms32(): void
	{
		self::assertSame(
			[
				'getValues' => ParityValuesDto::class,
				'getValuesNull' => ParityValuesDto::class,
				'getUntrustedValues' => InstalledVersionsGuard::satisfies('nette/forms', '>=3.2')
					? ParityValuesDto::class
					: ArrayHash::class,
				'getUntrustedValuesNull' => ParityValuesDto::class,
			],
			array_map(static fn (object $values): string => get_class($values), ParityForms::mappedValues()),
		);
	}

	public function testANestedContainerMapsItselfInTheCrateAndTheArrayView(): void
	{
		$values = ParityForms::nestedMappedContainer();

		self::assertInstanceOf(ArrayHash::class, $values['object']);
		self::assertInstanceOf(ParityValuesDto::class, $values['object']['person']);
		self::assertInstanceOf(ParityValuesDto::class, $values['array']['person']);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testACaseValueIsConvertedToTheBackedEnumFromForms324(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.2.4')) {
			$this->expectException(TypeError::class);
		}

		$values = ParityForms::enumCases();
		self::assertInstanceOf(ParityEnumDto::class, $values);
		self::assertSame(ParityKind::A, $values->kind);
		self::assertSame(ParityNumber::Two, $values->number);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAValueOutsideTheCasesFailsTheWrite(): void
	{
		$this->expectException(
			InstalledVersionsGuard::satisfies('nette/forms', '~3.2.4 <3.2.10') ? ValueError::class : TypeError::class,
		);
		ParityForms::enumOutsideTheCases();
	}

}
