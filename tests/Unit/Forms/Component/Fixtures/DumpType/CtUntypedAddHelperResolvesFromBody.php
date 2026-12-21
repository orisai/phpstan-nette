<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;
use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/**
 * add* helpers that declare no return type. PHPStan reflects the DECLARED return and infers nothing
 * from a body, so `addThing()` answers mixed there; the trace runs each body, so every child is the
 * class the body adds: `arms` the classes of both branches, `opaque` (no return) the control it
 * assigns.
 */
final class CtUntypedForm extends RawForm
{

	public function addThing(string $name)
	{
		$control = new TextInput();
		$this[$name] = $control;

		return $control;
	}

	public function addChained(string $name)
	{
		return $this->addText($name);
	}

	public function addArms(string $name, bool $long)
	{
		if ($long) {
			$control = new TextArea();
		} else {
			$control = new TextInput();
		}

		$this[$name] = $control;

		return $control;
	}

	public function addOpaque(string $name)
	{
		$this[$name] = new TextInput();
	}

}

final class CtUntypedAddHelperResolvesFromBody extends Control
{

	protected function createComponentForm(): CtUntypedForm
	{
		$form = new CtUntypedForm();
		$form->addThing('q');
		$form->addChained('chained');
		$form->addArms('arms', true);
		$form->addOpaque('opaque');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['q']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['chained']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['arms']); // => Nette\Forms\Controls\TextArea|Nette\Forms\Controls\TextInput
		dumpType($this['form']['opaque']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{q: string, chained: string, arms: string, opaque: string}
	}

}
