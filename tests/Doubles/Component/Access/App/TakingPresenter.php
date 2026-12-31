<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function array_map;
use function array_push;

final class TakingPresenter extends Presenter
{

	private OrderListener $listener;

	/**
	 * @param list<OrderControl> $orders
	 */
	public function actionCallables(CalledControl $called, array $orders): void
	{
		$called->run(function (OrderControl $order): void {
			$order['form']->addText('extra');
			$order->reload();
		});
		array_map(static fn (SiblingControl $sibling, ?OrderControl $order) => $order['form']->getValues(), [], $orders);
		$called->run(function (Form $form, TaggedControl $tagged): void {
			$form->addText('extra');
			$tagged['form']->setDefaults([]);
			$tagged['form']['extra']->setDisabled();
			array_map(function () use ($tagged): void {
				$tagged['form']->addText('captured');
			}, []);
		});
	}

	public function actionHandlers(): void
	{
		$form = $this['orderForm'];
		$form->onSuccess[] = function (OrderForm $form, array $values): void {
			$form->setDefaults($values);
			$form->getValues();
			$form->addText('extra');
			$same = $form;
			$same->addText('other');
			$order = $form['order'];
			if ($order instanceof OrderControl) {
				$order['form']->addText('extra');
			}

			array_map(fn () => $form->getValues(), []);
		};
		$form->onValidate['key'] = fn (OrderForm $form) => $form->addText('extra');
		$form->onError = [static function (OrderForm $form): void {
			$form->addText('extra');
		}];
		array_push($form->onSubmit, fn (OrderForm $form) => $form->addText('extra'));
		$handler = function (OrderForm $form): void {
			$form->addText('extra');
		};
		$form->onRender[] = $handler;
		$form->onSuccess[] = Closure::fromCallable(function (OrderForm $form): void {
			$form->addText('extra');
		});
		$form->addSubmit('save')->onClick[] = function (OrderForm $form): void {
			$form->addText('extra');
		};
		$this['order']->onSave[] = function (OrderControl $order, ItemsControl $items): void {
			$order['form']->addText('extra');
			$items['form']->addText('extra');
		};
		$this->listener->onOrder[] = function (OrderControl $order): void {
			$order['form']->addText('extra');
		};
		$this->listener->onOrder[] = fn (OrderForm $form) => $form->addText('extra');
	}

	public function actionNotKnown(OrderForm $given, bool $first): void
	{
		$given->onSuccess[] = fn (OrderForm $form, OrderControl $order) => $order['form'];
		$alias = $given;
		$alias->onSuccess[] = fn (OrderForm $form) => $form->addText('extra');
		$this['orderForm']->onSuccess ??= [];
		$this['orderForm']->onSuccess[] = $first
			? fn (OrderForm $form) => $form->addText('extra')
			: static fn (OrderForm $form) => $form->addText('extra');
	}

	protected function createComponentOrderForm(): OrderForm
	{
		return new OrderForm();
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

}
