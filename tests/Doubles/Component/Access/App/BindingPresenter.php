<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Closure;
use Nette\Application\UI\Presenter;

final class BindingPresenter extends Presenter
{

	public function actionDefault(OrderControl $order): void
	{
		Closure::bind(function (): void {
			$this['items']['form']->setDefaults([]);
		}, $order, OrderControl::class)();
		(function (): void {
			$this['items']['form']->setDefaults([]);
		})->call($order);
	}

}
