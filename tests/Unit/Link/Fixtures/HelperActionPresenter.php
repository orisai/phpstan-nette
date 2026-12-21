<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class HelperActionPresenter extends Presenter
{

	public function startup(): void
	{
		parent::startup();
		ActionHelper::check($this);
	}

}
