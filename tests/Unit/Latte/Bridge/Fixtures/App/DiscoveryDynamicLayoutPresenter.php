<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

final class DiscoveryDynamicLayoutPresenter extends Presenter
{

	public string $layoutName = 'x';

	public function renderDefault(): void
	{
		$this->setLayout($this->layoutName);
	}

}
