<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use ArrayObject;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function mt_rand;
use function PHPStan\dumpType;

/**
 * @return never
 */
function handlerEndsAbort()
{
	throw new LogicException();
}

final class HandlerEndsTerminator
{

	/**
	 * @return never
	 */
	public static function stop()
	{
		throw new LogicException();
	}

	/**
	 * @return never
	 */
	public function halt()
	{
		throw new LogicException();
	}

}

final class HandlerEndsHolder
{

	public HandlerEndsTerminator $terminator;

	public function __construct(HandlerEndsTerminator $terminator)
	{
		$this->terminator = $terminator;
	}

}

/**
 * @extends ArrayObject<int, mixed>
 */
final class HandlerEndsBuiltInOwner extends ArrayObject
{

	public function form(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = [$this, 'append'];

		return $form;
	}

}

/**
 * A button with an empty validation scope keeps its scope out of onSuccess when its click handler ends the request on
 * every path: `name` then stays required there.
 */
final class HandlerEndsShapes extends Control
{

	private HandlerEndsTerminator $terminator;

	public function __construct(HandlerEndsTerminator $terminator)
	{
		$this->terminator = $terminator;
	}

	protected function createComponentThrows(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			throw new LogicException();
		};

		return $form;
	}

	protected function createComponentExits(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			exit;
		};

		return $form;
	}

	protected function createComponentMethodReference(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = [$this, 'cancelled'];

		return $form;
	}

	protected function createComponentFunctionName(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null, ...<mixed>}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = 'Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\handlerEndsAbort';

		return $form;
	}

	protected function createComponentReturnsFirst(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			if (mt_rand(0, 1) === 1) {
				return;
			}

			throw new LogicException();
		};

		return $form;
	}

	protected function createComponentBlock(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			{
				throw new LogicException();
			}
		};

		return $form;
	}

	protected function createComponentElseIf(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			if (mt_rand(0, 1) === 1) {
				throw new LogicException();
			} elseif (mt_rand(0, 1) === 0) {
				throw new LogicException();
			} else {
				throw new LogicException();
			}
		};

		return $form;
	}

	protected function createComponentTryFinally(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function () use ($form): void {
			try {
				$form->reset();
			} catch (LogicException $e) {
				$form->reset();
			} finally {
				handlerEndsAbort();
			}
		};

		return $form;
	}

	protected function createComponentTryCatch(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function () use ($form): void {
			try {
				HandlerEndsTerminator::stop();
			} catch (LogicException $e) {
				$form->reset();
			}
		};

		return $form;
	}

	protected function createComponentSelfCall(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			self::stopHere();
		};

		return $form;
	}

	protected function createComponentParentError(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (): void {
			parent::error();
		};

		return $form;
	}

	protected function createComponentUnknownFunction(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			handlerEndsMissing(); // !! Function handlerEndsMissing not found.
		};

		return $form;
	}

	protected function createComponentPropertyReceiver(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (): void {
			$this->terminator->halt();
		};

		return $form;
	}

	protected function createComponentUnknownMethodReceiver(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (): void {
			$this->terminator->missing()->halt(); // !! Call to an undefined method Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerEndsTerminator::missing().
		};

		return $form;
	}

	protected function createComponentNewReceiver(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function (): void {
			(new HandlerEndsTerminator())->halt();
		};

		return $form;
	}

	protected function createComponentUnknownPropertyReceiver(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = function (): void {
			$this->missing->halt(); // !! Access to an undefined property Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerEndsShapes::$missing.
		};

		return $form;
	}

	protected function createComponentHolderProperty(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string|null}
		};
		$holder = new HandlerEndsHolder($this->terminator);
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = static function () use ($holder): void {
			$holder->terminator->halt();
		};

		return $form;
	}

	public function cancelled(): void
	{
		throw new LogicException();
	}

	/**
	 * @return never
	 */
	private static function stopHere()
	{
		throw new LogicException();
	}

}
