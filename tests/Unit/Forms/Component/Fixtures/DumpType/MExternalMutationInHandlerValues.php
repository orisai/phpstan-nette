<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/** @orisai-nette-component-scope parent add extForm */ final class MExternalMutationInHandlerValuesControl extends Control
{

	protected function createComponentExtForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('own');
		$form->onSuccess[] = [$this, 'succeeded'];
		$form->onSuccess[] = static function (AppForm $form, ArrayHash $values): void {
			dumpType($values); // => Nette\Utils\ArrayHash{own: string, flag: bool|null, extra: int|null}
		};

		return $form;
	}

	public function succeeded(AppForm $form): void
	{
		dumpType($form->getValues('array')); // => array{own: string, flag?: bool, extra?: int|null}
		$extra = $form['extra']; // !! Form component 'extra' may not exist.
		dumpType($extra); // => Nette\Forms\Controls\TextInput
		$this['extForm']['other']->setRequired(); // !! Form component 'other' does not exist.
	}

	public function handleFlag(): void
	{
		$this['extForm']->addCheckbox('flag');
	}

}

final class MExternalMutationInHandlerValuesPresenter extends Presenter
{

	protected function createComponentExtCtrl(): MExternalMutationInHandlerValuesControl
	{
		$control = new MExternalMutationInHandlerValuesControl();
		$control['extForm']->addInteger('extra');

		return $control;
	}

}
