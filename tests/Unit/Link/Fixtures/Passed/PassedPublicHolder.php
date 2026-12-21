<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

final class PassedPublicHolder
{

	public Presenter $presenter;

	public function __construct(Presenter $presenter)
	{
		$this->presenter = $presenter;
	}

}
