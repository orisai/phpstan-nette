<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside;

use Nette\Application\Application;
use Nette\Application\IPresenter;
use Nette\Application\UI\Presenter;

final class PresenterReadingHandler
{

	public function register(Application $application): void
	{
		$application->onPresenter[] = static function (Application $application, IPresenter $presenter): void {
			if ($presenter instanceof Presenter) {
				echo $presenter->getParameter('byHandler');
			}
		};
	}

}
