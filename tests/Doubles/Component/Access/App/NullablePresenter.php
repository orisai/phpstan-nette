<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class NullablePresenter extends Presenter
{

	private ?OrderControl $kept = null;

	public function actionDefault(): void
	{
		$kept = $this->kept;
		if ($kept !== null) {
			$kept['form']->setDefaults([]);
		}

		$this->kept?->getForm()->addText('extra');
		FormFiller::fillDeep($this->kept);
	}

	protected function createComponentOrder(): OrderControl
	{
		return $this->kept = new OrderControl();
	}

}
