<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Nette\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityLooseNames;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityNumericFactory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use TypeError;
use function array_keys;

// What phpstan-nette takes from nette/forms and nette/component-model about a numeric component name, on the installed
// line: a name of digits is valid and the container keys it as the integer PHP makes of it, an int offset reads, writes
// and tests the name of its decimal string, an int name is a TypeError under strict types and its decimal string
// otherwise, and no factory answers a name not starting with a lowercase letter.
final class ComponentNamesRuntimeParityTest extends TestCase
{

	use VersionGroupGate;

	public function testANameOfDigitsIsValidAndOtherNumbersAreNot(): void
	{
		$form = new Form();
		foreach (['1', '0', '01', '1e3', '10'] as $name) {
			$form->addText($name);
		}

		self::assertSame([1, 0, '01', '1e3', 10], self::names($form));
		self::assertSame('1', $form['1']->getName());

		foreach (['1.5', '-1', ' 1', '-0'] as $name) {
			try {
				$form->addText($name);
				self::fail($name);
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString("'" . $name . "'", $e->getMessage());
			}
		}
	}

	public function testAnIntOffsetIsTheNameOfItsDecimalString(): void
	{
		$form = new Form();
		$form[1] = new TextInput();
		$form['2'] = new TextInput();

		self::assertSame('1', $form['1']->getName());
		self::assertSame($form['2'], $form[2]);
		// @phpstan-ignore staticMethod.alreadyNarrowedType, orisai.nette.component.constantExistenceCheck, isset.offset
		self::assertTrue(isset($form[1]));
		unset($form[1]);
		self::assertSame([2], self::names($form));
	}

	public function testTheValuesKeyANumericNameAsPhpDoes(): void
	{
		$form = new Form();
		$form->addText('1')->setDefaultValue('a');
		$form->addContainer('2')->addText('01')->setDefaultValue('b');

		$values = $form->getValues();
		self::assertSame('a', $values->{'1'});
		self::assertSame('a', $values[1]);
		self::assertSame(['1' => 'a', '2' => ['01' => 'b']], $form->getValues('array'));
		// @phpstan-ignore staticMethod.alreadyNarrowedType
		self::assertSame([1, 2], array_keys($form->getValues('array')));
	}

	public function testAnIntNameIsATypeErrorUnderStrictTypesAndItsDecimalStringOtherwise(): void
	{
		$form = new Form();
		ParityLooseNames::addText($form, 1);
		// @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent
		self::assertSame('1', $form['1']->getName());

		$this->expectException(TypeError::class);
		// @phpstan-ignore argument.type
		$form->addText(1);
	}

	public function testNoFactoryAnswersANumericName(): void
	{
		$form = new ParityNumericFactory();

		// @phpstan-ignore staticMethod.alreadyNarrowedType
		self::assertNull($form->getComponent('1', false));
	}

	/**
	 * @return list<int|string>
	 */
	private static function names(Form $form): array
	{
		$names = [];
		foreach ($form->getComponents() as $key => $_) {
			$names[] = $key;
		}

		return $names;
	}

}
