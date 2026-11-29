<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// nette/forms 3.3 gives onSuccess's form to a second parameter typed as the form: the builder fires the handler with it
// there and the values first.
final class MEventFiredFormSecond33 extends Control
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
		dumpType($this['swapped']->getValues()); // => Nette\Utils\ArrayHash{base: string, late: string|null}
	}

}
