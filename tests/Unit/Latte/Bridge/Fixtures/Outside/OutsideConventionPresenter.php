<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Presenter;

abstract class OutsideConventionPresenter extends Presenter
{

	protected function templatePath(): string
	{
		return __DIR__ . '/../App/discoveryBranch.latte';
	}

}
