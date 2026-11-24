<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolvedVendor\EntityModel;

final class SavingControl extends \Nette\Application\UI\Control
{

	use SavesEntities;

	private EntityModel $model;

	public function __construct(EntityModel $model)
	{
		$this->model = $model;
	}

	public function render(): void
	{
		$this['saved']->getName();
	}

	private function entity(): Entity
	{
		return new Entity();
	}

}
