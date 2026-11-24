<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use ArrayObject;
use SplObjectStorage;

final class Facade extends BasicFacade
{

	private ArrayObject $rows;

	public function __construct(Repository $repository, SplObjectStorage $seen)
	{
		parent::__construct($repository);
		$this->rows = new ArrayObject([$repository, $seen]);
	}

}
