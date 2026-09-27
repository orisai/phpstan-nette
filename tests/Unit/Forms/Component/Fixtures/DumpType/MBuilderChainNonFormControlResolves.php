<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MBuilderChainNonFormControlInner extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addHidden('id');

		return $form;
	}

}

interface MBuilderChainNonFormControlFactory
{

	public function create(): MBuilderChainNonFormControlInner;

}

final class MBuilderChainNonFormControlResolves extends Control
{

	private MBuilderChainNonFormControlFactory $factory;

	protected function createComponentChild(): MBuilderChainNonFormControlInner
	{
		return $this->factory->create();
	}

	public function go(): void
	{
		dumpType($this['child']['form']['id']); // => Nette\Forms\Controls\HiddenField
	}

}
