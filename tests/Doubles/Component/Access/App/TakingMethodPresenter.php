<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;
use function array_map;

final class TakingMethodPresenter extends Presenter
{

	/**
	 * @param list<OrderControl> $orders
	 */
	public function actionDefault(CalledControl $called, array $orders): void
	{
		$called->run([$this, 'byArray']);
		array_map($this->byFirstClass(...), $orders);
		$this['orderForm']->onSuccess[] = [$this, 'handled'];
		$this['orderForm']->onSuccess[] = $this->handledToo(...);
		$this->called($this['order']);
		array_map([self::class, 'byClass'], $orders);
		array_map([$this, 'link'], []);
		array_map([$orders[0], 'reload'], []);
	}

	public function byArray(OrderControl $order): void
	{
		$order['form']->addText('extra');
	}

	public function handled(OrderForm $form): void
	{
		$form->addText('extra');
	}

	public static function byClass(OrderControl $order): void
	{
		$order['form']->addText('extra');
	}

	private function byFirstClass(OrderControl $order): void
	{
		$order['form']->addText('extra');
	}

	private function handledToo(OrderForm $form, SiblingControl $sibling): void
	{
		$form->addText('extra');
	}

	private function called(OrderControl $order): void
	{
		$order['form']->addText('extra');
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
