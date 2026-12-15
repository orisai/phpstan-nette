<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

final class ChildPresenter extends ParentPresenter
{

	public function actionShow(int $id, string $slug = ''): void
	{
	}

}
