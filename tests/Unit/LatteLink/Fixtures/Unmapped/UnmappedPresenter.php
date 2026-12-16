<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\Unmapped;

use Nette\Application\UI\Presenter;

final class UnmappedPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->link('missing');
	}

}
