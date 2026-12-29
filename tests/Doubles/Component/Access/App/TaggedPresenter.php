<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class TaggedPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$form = $this['tagged']['form'];
		$form->setDefaults([]);
		$form->onSuccess[] = static function (): void {
		};
		$form->addText('extra');
		$form->addSelect('list');
		$form->getValues();
		$this['tagged']['items']->redrawControl();
		$this['tagged']['items']['form']->setDefaults([]);
	}

	public function actionOpen(): void
	{
		$this['open']['form']->addSelect('list');
		unset($this['open']['form']['note']);
		$this['open']['form']['note']->setDisabled();
		$this['open']['form']->setDefaults([]);
		$this['open']['form']->getValues();
		$this['open']['form']->onSuccess[] = static function (): void {
		};
		$this['open']['items']['form']->setDefaults([]);
	}

	protected function createComponentTagged(): TaggedControl
	{
		return new TaggedControl();
	}

	protected function createComponentOpen(): OpenChildControl
	{
		return new OpenChildControl();
	}

}
