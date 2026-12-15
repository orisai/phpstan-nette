<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * A control named '0' is written by setDefaults() under the int key PHP makes of the name, also by a list item; a key
 * that is no literal may write every control.
 */
final class MFormSetDefaultsIntKey extends BasicFormControl
{

	private const SEVEN = '7';

	protected function createComponentKeyed(): AppForm
	{
		$form = new AppForm();
		$form->addText('0');
		$form->addText('name');
		$form->setDefaults([0 => 5, 'name' => 'x']);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{0: 5|string, name: string}

		return $form;
	}

	protected function createComponentQuoted(): AppForm
	{
		$form = new AppForm();
		$form->addText('0');
		$form->setDefaults(['0' => 5]);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{0: 5|string}

		return $form;
	}

	protected function createComponentListed(): AppForm
	{
		$form = new AppForm();
		$form->addText('0');
		$form->addText('1');
		$form->setDefaults([5, 6.5]);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{0: 5|string, 1: 6.5|string}

		return $form;
	}

	protected function createComponentConstant(): AppForm
	{
		$form = new AppForm();
		$form->addText('7');
		$form->setDefaults([self::SEVEN => 5]);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{7: 5|string}

		return $form;
	}

	protected function createComponentUnknown(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$form->setDefaults([$this->key() => 5]);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: bool|float|int|string|Stringable}

		return $form;
	}

	private function key(): string
	{
		return 'name';
	}

}
