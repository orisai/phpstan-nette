<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use function array_map;
use function call_user_func;
use function call_user_func_array;
use function register_shutdown_function;
use function usort;

final class CallableValues
{

	/** @var list<int> */
	public array $items = [];

	public function callUserFunc(): void
	{
		call_user_func([$this, 'helper'], new Traced());
		call_user_func_array([$this, 'other'], [new Traced()]);
		call_user_func(self::class . '::named', new Traced());
	}

	public function callUserFuncArrayOfAnUnreadArray(array $arguments): void
	{
		$traced = new Traced();
		$arguments[] = $traced;
		call_user_func_array([$this, 'helper'], $arguments);
	}

	public function arrayMap(): void
	{
		array_map([$this, 'helper'], [1]);
		usort($this->items, [$this, 'compare']);
	}

	public function closureInALocal(): void
	{
		$traced = new Traced();
		$closure = function () use ($traced): void {
			mark('inClosure', $traced);
		};
		$closure();
		$arrow = fn () => mark('inArrow', $traced);
		$arrow();
	}

	public function closureInALocalWrittenTwice(bool $flag): void
	{
		$traced = new Traced();
		$closure = function () use ($traced): void {
			mark('first', $traced);
		};
		if ($flag) {
			$closure = function () use ($traced): void {
				mark('second', $traced);
			};
		}

		$closure();
	}

	public function capturedWhereCreated(): void
	{
		$traced = new Traced();
		$closure = function () use ($traced): void {
			mark('captured', $traced);
		};
		$traced = null;
		$closure();
	}

	public function immediatelyInvoked(): void
	{
		$traced = new Traced();
		(function () use ($traced): void {
			mark('immediately', $traced);
		})();
	}

	public function invokable(): void
	{
		(new Invokable())(new Traced());
		$invokable = new Invokable();
		$invokable(new Traced());
	}

	public function stringCallable(): void
	{
		'Tests\\OriPhpstan\\Nette\\Unit\\Tracing\\Fixtures\\Soundness\\CallableValues::named'(new Traced());
		$name = self::class . '::named';
		$name(new Traced());
	}

	/**
	 * @param mixed $value
	 */
	public static function named($value): void
	{
		mark('named', $value);
	}

	public function keptForLater(): void
	{
		$traced = new Traced();
		register_shutdown_function(function () use ($traced): void {
			mark('atShutdown', $traced);
		});
	}

	public function keptByReference(): void
	{
		$traced = new Traced();
		register_shutdown_function(function () use (&$traced): void {
			mark('byReference', $traced);
		});
	}

	public function keptUnreadable(): void
	{
		$traced = new Traced();
		register_shutdown_function([$traced, 'unknown']);
	}

	public function returned(): callable
	{
		$traced = new Traced();

		return function () use ($traced): void {
			mark('returned', $traced);
		};
	}

	/**
	 * @param mixed $value
	 */
	private function helper($value = null): void
	{
		mark('helper', $value);
	}

	/**
	 * @param mixed $value
	 */
	private function other($value): void
	{
		mark('other', $value);
	}

	private function compare(int $a, int $b): int
	{
		mark('compared');

		return $a <=> $b;
	}

}
