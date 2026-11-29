<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

class MEventFiredPickingForm extends Form
{

	/** @var array<callable(mixed, self): void> */
	public $onPick = [];

	/**
	 * @param mixed $value
	 */
	public function pick($value): void
	{
		$this->onPick($value, $this);
	}

}

// The builder fires a stored handler with the object at the positions the event passes it at: a first-party event
// passing `$this` second, and a values parameter of the dispatched onSuccess, which is never the form.
final class MEventFiredHandlerArguments extends Control
{

	protected function createComponentPicking(): MEventFiredPickingForm
	{
		$form = new MEventFiredPickingForm();
		$form->addText('base');
		$form->onPick[] = static function ($value, MEventFiredPickingForm $picking): void {
			$picking->addText('picked');
		};
		$form->onPick[] = static function ($value): void {
			$value->addText('notPicked');
		};

		return $form;
	}

	protected function createComponentValuesFirst(): Form
	{
		$form = new Form();
		$form->addText('base');
		$form->onSuccess[] = static function (array $values): void {
			$values['notAdded'] = new TextInput();
		};

		return $form;
	}

	public function render(): void
	{
		dumpType($this['picking']->getValues()); // => Nette\Utils\ArrayHash{base: string, picked: string|null}
		dumpType($this['valuesFirst']->getValues()); // => Nette\Utils\ArrayHash{base: string}
	}

}
