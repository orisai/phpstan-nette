<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Exception;
use InvalidArgumentException;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\InvalidArgumentException as NetteInvalidArgumentException;
use Nette\InvalidStateException;
use RuntimeException;
use Throwable;

final class CaughtReadPresenter extends Presenter
{

	public bool $flag = false;

	public function __construct()
	{
		parent::__construct();
		if ($this->flag) {
			$this->addComponent(new Control(), 'conditional');
		}
	}

	public function actionCaught(): void
	{
		try {
			$this['conditional']->getName();
		} catch (NetteInvalidArgumentException $e) {
		}

		try {
			$this->getComponent('conditional')->getName();
		} catch (InvalidArgumentException $e) {
		}

		try {
			$this->offsetGet('conditional');
		} catch (LogicException $e) {
		}

		try {
			$this['conditional'];
		} catch (Exception $e) {
		}

		try {
			$this['later'];
		} catch (Throwable $e) {
		}

		try {
			$this['conditional'];
		} catch (RuntimeException | LogicException $e) {
		}

		try {
			try {
				$this['conditional'];
			} catch (RuntimeException $e) {
			}
		} catch (Throwable $e) {
		}
	}

	public function actionNotCaught(): void
	{
		try {
			$this['conditional'];
		} catch (RuntimeException $e) {
		}
	}

	public function actionNotCaughtByAnother(): void
	{
		try {
			$this['conditional'];
		} catch (InvalidStateException $e) {
		}
	}

	public function actionFinally(): void
	{
		try {
			$this['conditional'];
		} finally {
			$this->flag = true;
		}
	}

	public function actionInCatch(): void
	{
		try {
			$this->flag = false;
		} catch (Throwable $e) {
			$this['conditional'];
		}

		try {
			$read = function (): void {
				$this['conditional'];
			};
			$read();
		} catch (Throwable $e) {
		}

		try {
			$this['nope'];
		} catch (Throwable $e) {
		}

		$this['later'];
	}

}

final class CaughtReadAdder
{

	public function wire(CaughtReadPresenter $presenter): void
	{
		$presenter['later'] = new Control();
	}

}
