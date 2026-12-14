<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;

final class ExistencePresenter extends Presenter
{

	public bool $flag = false;

	public function __construct()
	{
		parent::__construct();
		$this->addComponent(new Control(), 'added');
		if ($this->flag) {
			$this->addComponent(new Control(), 'conditional');
		}
	}

	public function actionDefault(): void
	{
		$this['grid']->getName();
		$this['nope']->getName();
		$this->getComponent('nope')->getName();
		$this['added']->getName();
		$this['conditional']->getName();
		$this['Grid']->getName();
	}

	public function actionGuarded(): void
	{
		if (isset($this['nope'])) {
			$this['nope']->getName();
		}

		if (!isset($this['other'])) {
			return;
		}

		$this['other']->getName();
		$this->getComponent('maybe', false);
		$this['nope'] ?? null;
	}

	public function actionCheckedWithoutThrow(): void
	{
		if ($this->getComponent('nope', false) === null) {
			return;
		}

		$this['nope']->getName();
		if ($this->getComponent('other', false) instanceof Control) {
			$this->getComponent('other')->getName();
		}

		if ($this->offsetExists('third')) {
			$this['third']->getName();
		}
	}

	/** A container the body creates starts empty and closed: a read that certainly throws ends the path. */
	public function actionLocalMissing(): void
	{
		$local = new Control();
		$local['missing']->getName();
	}

	public function actionLocalSometimes(): void
	{
		$local = new Control();
		if ($this->flag) {
			$local['sometimes'] = new Control();
		}

		$local['sometimes']->getName();
	}

	public function actionLocalUnset(): void
	{
		$local = new Control();
		$local['held'] = new Control();
		$local['held']->getName();
		unset($local['held']);
		$local['held']->getName();
	}

	public function actionNested(): void
	{
		$this['grid']['inner']->getName();
	}

	public function actionAddedHere(): void
	{
		$this->addComponent(new Control(), 'later');
		$this['later']->getName();
	}

	public function actionConstantChecks(): void
	{
		if (isset($this['grid'])) {
			$this->flag = true;
		}

		$local = new Control();
		if (isset($local['none'])) {
			$this->flag = true;
		}

		if ($this->offsetExists('grid')) {
			$this->flag = true;
		}

		if (isset($this['nope'])) {
			$this->flag = true;
		}
	}

	protected function createComponentGrid(): Control
	{
		return new Control();
	}

}
