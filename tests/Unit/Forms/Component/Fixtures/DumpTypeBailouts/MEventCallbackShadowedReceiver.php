<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use function PHPStan\dumpType;

/**
 * The receiver of an event a closure is registered on is read where the registration is: a closure parameter of the
 * receiver's name is another variable.
 */
final class MEventCallbackShadowedReceiverEmitter extends BasicFormControl
{

	/** @var array<callable> */
	public array $onAfterSuccess = [];

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('emitted');

		return $form;
	}

}

final class MEventCallbackShadowedReceiverOther extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('other');

		return $form;
	}

}

final class MEventCallbackShadowedReceiver extends Control
{

	private MEventCallbackShadowedReceiverEmitter $emitter;

	public function __construct(MEventCallbackShadowedReceiverEmitter $emitter)
	{
		$this->emitter = $emitter;
	}

	protected function createComponentChild(): MEventCallbackShadowedReceiverEmitter
	{
		$cmp = $this->emitter;
		$cmp->onAfterSuccess[] = function (AppForm $form, MEventCallbackShadowedReceiverOther $cmp): void {
			dumpType($form['emitted']); // => Nette\Forms\Controls\TextInput
			dumpType($cmp); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\MEventCallbackShadowedReceiverOther
		};

		return $cmp;
	}

}
