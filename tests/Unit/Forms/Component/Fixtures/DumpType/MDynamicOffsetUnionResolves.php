<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use function PHPStan\dumpType;

final class MDynamicOffsetUnionResolves extends BasicFormControl
{

	/** @return array<int, string> */
	private function names(): array
	{
		return ['a', 'b'];
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addCheckbox('b');

		return $form;
	}

	public function render(): void
	{
		foreach ($this->names() as $name) {
			dumpType($this['form'][$name]); // => Nette\Forms\Controls\Checkbox|Nette\Forms\Controls\TextInput
		}
	}

}
