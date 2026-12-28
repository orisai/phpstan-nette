<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeAnotherForm;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * What a builder writes into its form is read off another form: a value, a control's value, the items and a condition.
 */
final class MFormBuiltOfAnotherFormsValues extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('size', null, [1 => 'S', 2 => 'M']);
		$form->addText('label');

		return $form;
	}

	protected function createComponentOrder(): AppForm
	{
		$form = new AppForm();
		$form->addText('size')->setDefaultValue($this['form']->getValues()->size);
		$form->addText('label')->setDefaultValue($this['form']['label']->getValue());
		$size = $this['form']['size']->getValue();
		$form->addText('local')->setDefaultValue($size);
		$form->addSelect('pick', null, [1 => 'a'] + ($size === null ? [] : [$size => 'b']));
		$form->addText('known')->setDefaultValue(isset($this['form']['missing']) ? 1 : 'text');

		return $form;
	}

	public function read(): void
	{
		dumpType($this['order']->getValues()); // => Nette\Utils\ArrayHash{size: 1|2|string, label: string, local: 1|2|string, pick: 1|2|null, known: 1|string}
	}

}
