<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MEventCallbackFormParamResolvesEmitter extends BasicFormControl
{

	/** @var array<callable> */
	public array $onAfterSuccess = [];

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('emitterField');

		return $form;
	}

}

final class MEventCallbackFormParamResolves extends Control
{

	private MEventCallbackFormParamResolvesEmitter $emitter;

	protected function createComponentChild(): MEventCallbackFormParamResolvesEmitter
	{
		$cmp = $this->emitter;
		$cmp->onAfterSuccess[] = function (AppForm $form): void {
			dumpType($form['emitterField']); // => Nette\Forms\Controls\TextInput
		};

		return $cmp;
	}

}
