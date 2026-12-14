<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/** Before nette/forms 3.3 a second parameter gets the values whatever its type: the builder hands the handler no form. */
final class MEventFiredFormSecond31 extends Control
{

	protected function createComponentSwapped(): Form
	{
		$form = new Form();
		$form->addText('base');
		$form->onSuccess[] = [$this, 'swappedSucceeded'];

		return $form;
	}

	public function swappedSucceeded(array $values, Form $form): void
	{
		$form->addText('late');
	}

	public function render(): void
	{
		dumpType($this['swapped']->getValues()); // => Nette\Utils\ArrayHash{base: string}
	}

}
