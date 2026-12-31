<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function assert;

final class ComputedNamePresenter extends Presenter
{

	public function actionDefault(string $name): void
	{
		$order = $this[$name];
		assert($order instanceof OrderControl);
		$order->reload();
		$order['form']->addText('extra');
		$form = $order[$name];
		assert($form instanceof Form);
		$form->addText('extra');
	}

	public function actionTagged(string $name): void
	{
		$tagged = $this->getComponent($name);
		assert($tagged instanceof TaggedControl);
		$tagged['form']->setDefaults([]);
		$tagged['form']->addSubmit('extra');
	}

	public function actionOpened(string $name): void
	{
		$opened = $this[$name];
		assert($opened instanceof OpenControl);
		$opened['form']->addText('extra');
	}

	public function actionOther(string $name): void
	{
		$other = $this[$name];
		assert($other instanceof self);
		$other['form']->setDefaults([]);
	}

	public function actionChecked(string $name): void
	{
		if ($this[$name] instanceof OrderControl) {
			$this[$name]['form']->addText('extra');
		}
	}

}
