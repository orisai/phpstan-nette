<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class WriteReadBack
{

	/**
	 * @param int|string $maybeInt
	 * @param string|list<string> $maybeList
	 */
	public function writes($maybeInt, $maybeList): void
	{
		$form = new ApplicationForm();
		$form->addText('count')->setDefaultValue(5);
		$form->addFloat('ratio')->setDefaultValue(1);
		$form->addInteger('age')->setDefaultValue('7');
		$form->addText('label')->setDefaultValue($maybeInt);
		$form->addText('note')->setDefaultValue($maybeList);
		$form->addText('name')->setDefaultValue('x');
		$form->addSelect('size', null, ['s' => 'S', 1 => 'One']);
		$form->addMultiSelect('tags', null, ['a' => 'A']);
		$form['size']->setDefaultValue('xl');
		$form['size']->setDefaultValue('1');
		$form['tags']->setDefaultValue(['a', 'b']);
		$form->setDefaults(['size' => 'xl', 'name' => 5]);
	}

}
