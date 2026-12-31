<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class HandingPresenter extends Presenter
{

	public function actionDefault(FormFiller $filler, callable $unknown): void
	{
		FormFiller::fill($this['order']['form']);
		FormFiller::fillDeep($this['order']);
		FormFiller::look($this['order']['form']);
		$filler->keep($this['order']['form']);
		$unknown($this['order']['form']);
		$form = $this['order']['form'];
		FormFiller::disable($form);
		FormFiller::fill($this['tagged']['form']);
		FormFiller::fill(new OrderForm());
		$this->own($this['order']['form']);
		FormFiller::retry($this['order']['form'], 1);
		FormFiller::retry($this['tagged']['form'], 1);
		FormFiller::fillOthers($this['shown']['form'], []);
		FormFiller::fillOther($this['shown']['form']);
		FormFiller::fillLater($this['order']['form']);
	}

	private function own(Form $form): void
	{
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

	protected function createComponentShown(): ShownControl
	{
		return new ShownControl();
	}

	protected function createComponentTagged(): TaggedControl
	{
		return new TaggedControl();
	}

}
