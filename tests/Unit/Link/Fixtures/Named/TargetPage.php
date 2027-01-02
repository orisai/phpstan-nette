<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named;

use Nette\Application\UI\Presenter;

final class TargetPage extends Presenter
{

	public function actionShow(int $id): void
	{
	}

}
