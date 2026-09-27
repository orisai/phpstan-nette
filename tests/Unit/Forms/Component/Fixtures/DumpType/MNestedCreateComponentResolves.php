<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MNestedCreateComponentInner extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addHidden('id');

		return $form;
	}

}

final class MNestedCreateComponentResolves extends Control
{

	private MNestedCreateComponentInner $inner;

	protected function createComponentChild(): MNestedCreateComponentInner
	{
		$cmp = $this->inner;

		return $cmp;
	}

	public function go(): void
	{
		// The leading backslash this line used to carry was the only place a FormShape class name
		// reached a type description unnormalised; FormShape now spells every class name bare.
		dumpType($this['child']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\MNestedCreateComponentInner
		dumpType($this['child']['form']['id']); // => Nette\Forms\Controls\HiddenField
	}

}
