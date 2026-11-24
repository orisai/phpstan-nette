<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use SplObjectStorage;

final class FacadeFactory
{

	public function create(): Facade
	{
		return new Facade(new Repository(), new SplObjectStorage());
	}

}
