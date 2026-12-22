<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/** A values array is judged by its own form after the variable of the form is rebound. */
final class DynamicValueReadAfterRebinding extends Control
{

	protected function createComponentA(): Form
	{
		$form = new Form();
		$form->addText('x');

		return $form;
	}

	protected function createComponentB(): Form
	{
		$form = new Form();
		if ($this->presenter->isAjax()) {
			$form->addText('y');
		}

		return $form;
	}

	public function rebound(): void
	{
		$form = $this['a'];
		$arr = $form->getValues('array');
		$form = $this['b']; // !! Value assigned to variable $form is never read.
		dumpType($arr); // => array{x: string}
		echo $arr['y']; // !! Offset 'y' does not exist on array{x: string}.
	}

	public function process(Form $other, string $name): void
	{
		$form = $this['a'];
		$arr = $form->getValues('array');
		dumpType($arr[$name]); // => mixed
		$form = $other; // !! Value assigned to variable $form is never read.
		dumpType($arr[$name]); // => mixed
	}

}
