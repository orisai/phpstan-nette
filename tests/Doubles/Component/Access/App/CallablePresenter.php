<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class CallablePresenter extends Presenter
{

	public function actionDefault(CalledControl $called): void
	{
		$called->run(function (): void {
			$this['form']->addText('own');
			$this['called']['form']->addText('extra');
			$this['order']['form']->addText('extra');
		});
		$order = $this['order'];
		$called->run(static function () use ($order): void {
			$order['form']->addText('extra');
		});
		$called->run(fn () => $this['order']['form']->addText('extra'));
		$called->run([$this, 'extend']);
	}

	public function extend(): void
	{
		$this['order']['form']->addText('extra');
	}

	public function actionEvents(): void
	{
		$this['form']->onSuccess[] = function (Form $form): void {
			$form->addText('own');
			$this['order']['form']->addText('extra');
		};
		$this['order']->onSave[] = function (): void {
			$this['order']['form']->addText('extra');
		};
	}

	public function actionInPlace(): void
	{
		(function (): void {
			$this['order']['form']->addText('extra');
		})();
		Closure::bind(function (): void {
			$this['form']->addText('bound');
		}, $this['order'], OrderControl::class)();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

	protected function createComponentCalled(): CalledControl
	{
		return new CalledControl();
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

}
