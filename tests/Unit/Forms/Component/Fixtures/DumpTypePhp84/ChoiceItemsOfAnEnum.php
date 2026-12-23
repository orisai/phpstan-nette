<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function array_column;
use function PHPStan\dumpType;

enum ChoiceItemsOfAnEnumDigit: string
{

	case One = '1';

	case Two = '2';

}

/** The backing value '1' of a string enum is the int key 1 */
final class ChoiceItemsOfAnEnum extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('digit', 'Digit', array_column(ChoiceItemsOfAnEnumDigit::cases(), 'name', 'value'))
			->setRequired();
		$form->onSuccess[] = static function (AppForm $form): void {
			dumpType($form->getValues('array')); // => array{digit: 1|2}
		};

		return $form;
	}

}
