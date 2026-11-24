<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolvedVendor;

final class EntityModel
{

	/**
	 * @template E of object
	 * @param E $entity
	 * @return E
	 */
	public function persist(object $entity): object
	{
		return $entity;
	}

}
