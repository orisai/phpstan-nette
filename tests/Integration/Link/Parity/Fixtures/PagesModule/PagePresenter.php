<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule;

use Nette\Application\UI\Presenter;

/** Pages with a method, with a template only, and none. */
final class PagePresenter extends Presenter
{

	public function actionWithAction(): void
	{
	}

	public function renderWithRender(): void
	{
	}

}
