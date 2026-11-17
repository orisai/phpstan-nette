<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Presenter;

final class PrecisionEarlySendPresenter extends Presenter
{

	public bool $early = false;

	public function actionDefault(): void
	{
		if ($this->early) {
			$this->template->early = true;
			$this->sendTemplate();
		}

		$this->template->late = true;
	}

}
