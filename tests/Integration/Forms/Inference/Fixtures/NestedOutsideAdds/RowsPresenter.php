<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Presenter;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class RowsPresenter extends Presenter
{

	public function handleRead(): void
	{
		$this['literal']['rep'][1]['added']; // possible
		$this['literal']['rep'][1]['nope']; // missing
		$this['computed']['rep'][1]['added']; // possible
		$this['computed']['rep'][1]['nope']; // missing
		$this['iterated']['rep'][1]['added']; // possible
		$this['iterated']['rep'][1]['nope']; // missing
		$this['created']['rep'][1]['added']; // possible
		$this['created']['rep'][1]['nope']; // missing
		$this['local']['rep'][1]['added']; // possible
		$this['local']['rep'][1]['nope']; // missing
		$this['getter']['rep'][1]['added']; // possible
		$this['getter']['rep'][1]['nope']; // missing
		$this['handed']['rep'][1]['added']; // possible
		$this['handed']['rep'][1]['nope']; // missing
		$this['below']['rep'][1]['in']['added']; // possible
		$this['below']['rep'][1]['in']['nope']; // possible
		$this['belowEach']['rep'][1]['in']['added']; // possible
		$this['belowEach']['rep'][1]['in']['nope']; // possible
		$this['untouched']['rep'][1]['added']; // missing
	}

	public function handleLiteral(string $name): void
	{
		$this['literal']['rep'][0]->addText('added');
	}

	public function handleComputed(string $name): void
	{
		$this['computed']['rep'][$name]->addText('added');
	}

	public function handleIterated(string $name): void
	{
		foreach ($this['iterated']['rep']->getContainers() as $row) {
			$row->addText('added');
		}
	}

	public function handleCreated(string $name): void
	{
		$rows = $this['created']['rep'];
		$rows->createOne()->addText('added');
	}

	public function handleLocal(string $name): void
	{
		$row = $this['local']['rep'][1];
		$row->addText('added');
	}

	public function handleGetter(string $name): void
	{
		$this->row()->addText('added');
	}

	public function handleHanded(string $name): void
	{
		$this->fill($this['handed']['rep'][1]);
	}

	public function handleBelow(string $name): void
	{
		$this['below']['rep'][1]['in']->addText('added');
	}

	public function handleBelowEach(string $name): void
	{
		foreach ($this['belowEach']['rep']->getContainers() as $row) {
			$row['in']->addText('added');
		}
	}

	protected function createComponentLiteral(): AppForm
	{
		return $this->form();
	}

	protected function createComponentComputed(): AppForm
	{
		return $this->form();
	}

	protected function createComponentIterated(): AppForm
	{
		return $this->form();
	}

	protected function createComponentCreated(): AppForm
	{
		return $this->form();
	}

	protected function createComponentLocal(): AppForm
	{
		return $this->form();
	}

	protected function createComponentGetter(): AppForm
	{
		return $this->form();
	}

	protected function createComponentHanded(): AppForm
	{
		return $this->form();
	}

	protected function createComponentBelow(): AppForm
	{
		return $this->form();
	}

	protected function createComponentBelowEach(): AppForm
	{
		return $this->form();
	}

	protected function createComponentUntouched(): AppForm
	{
		return $this->form();
	}

	private function row(): Container
	{
		return $this['getter']['rep'][1];
	}

	private function fill(Container $container): void
	{
		$container->addText('added');
	}

	private function form(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('own');
			$row->addContainer('in')->addText('own');
		});

		return $form;
	}

}
