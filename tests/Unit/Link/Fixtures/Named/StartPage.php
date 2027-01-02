<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named;

use Nette\Application\UI\Presenter;

final class StartPage extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Target:show', 1);
		$this->link('Target:show');
		$this->link('Missing:show');
		$this->link(':' . TargetPage::class . ':show');
		$this->link(':' . TargetPage::class . ':show', 1);
		$this->link(':Broken:show');
	}

}
