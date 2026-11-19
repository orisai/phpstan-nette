<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

final class DiscoveryRedirectingRenderPresenter extends Presenter
{

	public function renderDetail(): void
	{
		$this->redirect('this');
	}

}
