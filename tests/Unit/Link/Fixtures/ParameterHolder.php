<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ParameterHolder
{

	private Presenter $presenter;

	public function __construct(Presenter $presenter)
	{
		$this->presenter = $presenter;
	}

	/**
	 * @return mixed
	 */
	public function value()
	{
		return $this->presenter->getParameter('held');
	}

}
