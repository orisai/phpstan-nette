<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class GettingPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['giving']->getForm()->render();
		$this['giving']->getForm()->addText('extra');
		$form = $this['giving']->getForm();
		$form['note']->setDisabled();
		$form->setDefaults([]);
		$this['giving']->same()->getForm()->getValues();
		FormFiller::fill($this['giving']->getForm());
		FormFiller::look($this['giving']->getForm());
		$this['giving']->getItems()->redrawControl();
		$this['giving']->getItems()['form']->setDefaults([]);
		$this['giving']->getKept()->setDefaults([]);
		$this['giving']->createForm()->setDefaults([]);
		foreach ($this['giving']->getForms() as $listed) {
			$listed->setDefaults([]);
		}
	}

	/**
	 * @param list<GivingControl> $all
	 */
	public function actionGiven(GivingControl $given, array $all): void
	{
		$given->getForm()->setDefaults([]);
		foreach ($all as $one) {
			$one['form']->setDefaults([]);
			$one->getForm()->setDefaults([]);
		}

		[$first] = $all;
		$first['form']->setDefaults([]);
		$all[1]['form']->setDefaults([]);
	}

	protected function createComponentGiving(): GivingControl
	{
		return new GivingControl(new \Nette\Application\UI\Form());
	}

}
