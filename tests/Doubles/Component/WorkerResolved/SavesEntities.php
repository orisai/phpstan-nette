<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

trait SavesEntities
{

	public function save(): void
	{
		$this->model->persist($this->entity());
	}

}
