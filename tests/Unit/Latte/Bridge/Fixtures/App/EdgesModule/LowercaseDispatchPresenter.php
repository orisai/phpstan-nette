<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule;

use Nette\Application\UI\Presenter;

/** A method whose name goes on in lowercase past the action or render prefix dispatches no view. */
final class LowercaseDispatchPresenter extends Presenter
{

	public function renderDefault(): void
	{
	}

	public function actionable(): void
	{
	}

	public function rendering(): void
	{
	}

}
