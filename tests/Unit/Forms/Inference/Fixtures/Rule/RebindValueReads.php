<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use ArrayAccess;
use Exception;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class RebindValueReads
{

	public static function open(string $dynamic): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addText($dynamic);

		return $form;
	}

	public function established(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$form['nope'];
		echo $values->nope;
	}

	public function assigned(string $dynamic, AppForm $other): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$form = $other;
		$form['nope'];
		echo $values->nope;
	}

	/**
	 * @param list<AppForm> $others
	 */
	public function looped(string $dynamic, array $others): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		foreach ($others as $form) {
		}

		$form['nope'];
		echo $values->nope;
	}

	public function extracted(string $dynamic, AppForm $other): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		extract(['form' => $other]);
		$form['nope'];
		echo $values->nope;
	}

	public function closureLocal(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$form['nope'];
		$reset = static function (): void {
			$form = null;
		};
		echo $values->nope;
	}

	public function propertyStore(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$form['nope'];
		$form->action = '/x';
		echo $values->nope;
	}

	public function laterIteration(string $dynamic, AppForm $other): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		for ($i = 0; $i < 2; $i++) {
			if ($i === 1) {
				$form['nope'];
				echo $values->nope;
			}

			$form = $other;
		}
	}

	public function caught(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		try {
			self::mayThrow();
		} catch (RebindValueReadsException $form) {
		}

		$form['nope'];
		echo $values->nope;
	}

	public static function closed(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');

		return $form;
	}

	/**
	 * @param list<object> $others
	 */
	public function valuesLooped(array $others): void
	{
		$values = self::closed()->getValues();
		foreach ($others as $values) {
		}

		echo $values->nope;
	}

	public function valuesCaught(): void
	{
		$values = self::closed()->getValues();
		try {
			self::mayThrow();
		} catch (RebindValueReadsException $values) {
		}

		echo $values->nope;
	}

	public function readBeforeRebind(string $dynamic): void
	{
		$form = self::open($dynamic);
		$form['nope'];
		$form = self::open($dynamic);
		$values = $form->getValues();
		echo $values->nope;
	}

	public function passedByValue(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$this->inspect($values);
		$this->inspect($form);
		$form['nope'];
		echo $values->nope;
	}

	public function passedByReference(string $dynamic): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$this->rebind($values);
		$form['nope'];
		echo $values->nope;
	}

	public function passedToAnUnknownCallee(string $dynamic, object $inspector): void
	{
		$form = self::open($dynamic);
		$values = $form->getValues();
		$inspector->inspect($values);
		$form['nope'];
		echo $values->nope;
	}

	/**
	 * @param mixed $value
	 */
	public function inspect($value): void
	{
	}

	/**
	 * @param mixed $value
	 * @param-out mixed $value
	 */
	public function rebind(&$value): void
	{
		$value = null;
	}

	public static function mayThrow(): void
	{
		throw new RebindValueReadsException();
	}

}

/**
 * @implements ArrayAccess<string, int>
 */
final class RebindValueReadsException extends Exception implements ArrayAccess
{

	/**
	 * @param mixed $offset
	 */
	public function offsetExists($offset): bool
	{
		return true;
	}

	/**
	 * @param mixed $offset
	 */
	public function offsetGet($offset): int
	{
		return 1;
	}

	/**
	 * @param mixed $offset
	 * @param mixed $value
	 */
	public function offsetSet($offset, $value): void
	{
	}

	/**
	 * @param mixed $offset
	 */
	public function offsetUnset($offset): void
	{
	}

}
