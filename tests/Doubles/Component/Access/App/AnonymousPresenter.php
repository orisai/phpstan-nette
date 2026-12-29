<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use function count;

final class AnonymousPresenter extends Presenter
{

	private ControlFactory $factory;

	public function __construct(ControlFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function actionDefault(): void
	{
		$own = new class extends Control {

		};
		$own->addComponent(new OrderControl(), 'order');
		$extended = new class extends OrderControl {

		};
		$extended->addComponent(new OrderControl(), 'order');
	}

	protected function createComponentGiven(): Control
	{
		return $this->factory->create();
	}

	public function actionGiven(): int
	{
		return count($this['given']->getComponents());
	}

}
