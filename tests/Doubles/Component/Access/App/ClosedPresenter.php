<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Controls\TextInput;

final class ClosedPresenter extends Presenter
{

	public function actionDefault(string $name): void
	{
		$this['order']->reload();
		$this['order']->onSave[] = static function (): void {
		};
		$this['order']->addColumn('x');
		$this['order']->getForm()->setDefaults([]);
		$this['order']['form']->addText('extra');
		$this['order']['form']['extra'] = new TextInput();
		$this['order']['form']->addComponent(new TextInput(), $name);
		unset($this['order']['form']['note']);
		$this['order']['form']->removeComponent($this['order']['form']['note']);
		$this['order']['form']['note']->setDisabled();
		$this['order']['form']->setDefaults([]);
		$this['order']['form']['note']->setDefaultValue('x')->setRequired();
		$this['order']['form']->getValues();
		$this['order']['form']->onSuccess[] = static function (Form $form): void {
			$form->setDefaults([]);
		};
		$this['order']['form']['note']->getControl();
		if (isset($this['order']['form'])) {
			return;
		}
	}

	public function actionLocals(): void
	{
		$form = $this['order']['form'];
		$form->setDefaults([]);
		$unused = $this['order']['form'];
		$order = $this->getComponent('order');
		$order->getComponent('form')->setValues([]);
		$this['order-form']->setDefaults([]);
		$this['order']['items']->redrawControl();
		$this['order']['items']['form']->setDefaults([]);
	}

	public function actionOwn(): void
	{
		$this['form']->setDefaults([]);
		$this['form']['note']->setDisabled();
		$this['form']['order'] = new OrderControl();
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');

		return $form;
	}

}
