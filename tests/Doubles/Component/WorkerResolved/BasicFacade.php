<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

abstract class BasicFacade
{

	protected Repository $repository;

	public function __construct(Repository $repository)
	{
		$this->repository = $repository;
	}

}
