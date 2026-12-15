<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

final class PersistentTargetPresenter extends ThemedPresenter
{

	/** @persistent */
	public $sort;

	/** @persistent */
	public $limit = 10;

	public function actionDefault(): void
	{
	}

	public function actionEdit(int $id): void
	{
	}

}
