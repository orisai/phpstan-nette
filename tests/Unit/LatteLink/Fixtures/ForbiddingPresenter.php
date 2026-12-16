<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Presenter;

final class ForbiddingPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameter('guest') !== null) {
			throw new ForbiddenRequestException();
		}
	}

}
