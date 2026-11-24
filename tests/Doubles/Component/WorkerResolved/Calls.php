<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolvedVendor\EntityModel;

final class Calls
{

	private EntityModel $model;

	public function __construct(EntityModel $model)
	{
		$this->model = $model;
	}

	/**
	 * @param array<mixed> $criteria
	 */
	public function each(CallingPresenter $presenter, array $criteria): void
	{
		$this->model->each($presenter);
		foreach ($criteria as $value) {
			$this->model->refresh($value);
		}
	}

	public function refreshed(RefreshedPresenter $presenter): void
	{
		$this->model->refresh($presenter);
	}

}
