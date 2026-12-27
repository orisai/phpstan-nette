<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Later;

use Nette\Application\UI\Presenter;
use Nette\ComponentModel\IComponent;
use stdClass;

/** Every action reads components whose handlers, kept by code the trace does not read, flash, redraw and redirect. */
final class HandlingPresenter extends Presenter
{

	private GridFactory $grids;

	public function injectGrids(GridFactory $grids): void
	{
		$this->grids = $grids;
	}

	protected function startup(): void
	{
		parent::startup();
		$this['first'];
		$this['second'];
		$this['third'];
		$this['fourth'];
		$this['fifth'];
		$this['sixth'];
		$this->template->started = true;
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->menu = true;
	}

	public function renderPage1(): void
	{
		$this->template->page = 1;
	}

	public function renderPage2(): void
	{
		$this->template->page = 2;
	}

	public function renderPage3(): void
	{
		$this->template->page = 3;
	}

	public function renderPage4(): void
	{
		$this->template->page = 4;
	}

	public function renderPage5(): void
	{
		$this->template->page = 5;
	}

	public function renderPage6(): void
	{
		$this->template->page = 6;
	}

	public function renderPage7(): void
	{
		$this->template->page = 7;
	}

	public function renderPage8(): void
	{
		$this->template->page = 8;
	}

	public function renderPage9(): void
	{
		$this->template->page = 9;
	}

	public function renderPage10(): void
	{
		$this->template->page = 10;
	}

	public function renderPage11(): void
	{
		$this->template->page = 11;
	}

	public function renderPage12(): void
	{
		$this->template->page = 12;
	}

	public function renderPage13(): void
	{
		$this->template->page = 13;
	}

	public function renderPage14(): void
	{
		$this->template->page = 14;
	}

	public function renderPage15(): void
	{
		$this->template->page = 15;
	}

	public function renderPage16(): void
	{
		$this->template->page = 16;
	}

	public function renderPage17(): void
	{
		$this->template->page = 17;
	}

	public function renderPage18(): void
	{
		$this->template->page = 18;
	}

	public function renderPage19(): void
	{
		$this->template->page = 19;
	}

	public function renderPage20(): void
	{
		$this->template->page = 20;
	}

	public function renderPage21(): void
	{
		$this->template->page = 21;
	}

	public function renderPage22(): void
	{
		$this->template->page = 22;
	}

	public function renderPage23(): void
	{
		$this->template->page = 23;
	}

	public function renderPage24(): void
	{
		$this->template->page = 24;
	}

	public function renderPage25(): void
	{
		$this->template->page = 25;
	}

	public function actionSignOut(): void
	{
		$this->getUser()->logout(true);
		$this->redirect('Sign:in');
	}

	protected function createComponentFirst(): IComponent
	{
		return $this->grid();
	}

	protected function createComponentSecond(): IComponent
	{
		return $this->grid();
	}

	protected function createComponentThird(): IComponent
	{
		return $this->grid();
	}

	protected function createComponentFourth(): IComponent
	{
		return $this->grid();
	}

	protected function createComponentFifth(): IComponent
	{
		return $this->grid();
	}

	protected function createComponentSixth(): IComponent
	{
		return $this->grid();
	}

	private function grid(): IComponent
	{
		$changed = new stdClass();

		return $this->grids->create(
			function (): void {
				$this->flashMessage('Deleted.');
				$this->redirect('this');
			},
			function (): void {
				if ($this->isAjax()) {
					$this->flashMessage('Activated.');
					$this->redrawControl('grid');
				} else {
					$this->redirect('this');
				}
			},
			function () use ($changed): void {
				$changed->name = 'changed';
				$this->template->message = $changed->name;
				$this->redrawControl('grid');
			},
		);
	}

}
