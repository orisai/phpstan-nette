<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

final class PassedHolder
{

	private Presenter $copy;

	public function __construct(private Presenter $presenter)
	{
		$this->copy = $presenter;
	}

	public function value(): void
	{
		$held = $this->presenter;
		$held->getParameter('held');
	}

	public function swap(): void
	{
		$this->presenter = $this->copy;
		$this->copy = $this->presenter;
	}

}
