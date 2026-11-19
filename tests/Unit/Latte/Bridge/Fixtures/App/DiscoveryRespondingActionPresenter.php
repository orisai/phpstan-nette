<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

final class DiscoveryRespondingActionPresenter extends Presenter
{

	public function actionDetail(): void
	{
		$this->sendPayload();
	}

}
