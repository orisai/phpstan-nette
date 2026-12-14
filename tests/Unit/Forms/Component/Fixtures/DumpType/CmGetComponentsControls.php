<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

/**
 * getComponents()/getControls() narrow to the union of the children the shape holds, and all three
 * spellings agree. The third reads the form into a local first, the spelling every .latte writes:
 * the form-level access carries the shape, so the local carries it for the iterator extension.
 * A form-level access handing back the bare class would leave the local nothing to narrow, so
 * this spelling is the one to keep.
 */
final class CmGetComponentsControls extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addText('email');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getComponents()); // => Iterator<int|string, Nette\Forms\Controls\TextInput>
		dumpType($this['form']->getControls()); // => Iterator<int|string, Nette\Forms\Controls\TextInput>
		$form = $this['form'];
		dumpType($form->getControls()); // => Iterator<int|string, Nette\Forms\Controls\TextInput>
	}

}
