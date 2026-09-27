<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MFactoryCallReturnFactory
{

	public function create(): AppForm
	{
		$form = new AppForm();
		$form->addText('fromFactory');

		return $form;
	}

}

final class MFactoryCallReturnResolves extends Control
{

	private MFactoryCallReturnFactory $factory;

	protected function createComponentForm(): AppForm
	{
		return $this->factory->create();
	}

	public function go(): void
	{
		dumpType($this['form']['fromFactory']); // => Nette\Forms\Controls\TextInput
	}

}
