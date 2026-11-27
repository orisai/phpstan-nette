<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures;

use Closure;
use Exception;
use stdClass;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Outside\ComposerOutside;
use Throwable;

abstract class ComposerBase
{

	/** @var list<int> */
	public array $items = [];

	public bool $flag = false;

	public function branches(): void
	{
		if ($this->flag) {
			mark('inIf');
		} elseif (true) {
			mark('inElseif');
		} else {
			mark('neverElse');
		}

		if (false) {
			mark('neverIf');
		}

		mark('after');
	}

	public function operands(): void
	{
		$this->flag && $this->helper();
		$this->flag ? $this->other() : null;
	}

	public function exits(): void
	{
		if ($this->flag) {
			return;
		}

		mark('afterReturn');
		if (!$this->flag) {
			throw new Exception();
		}

		mark('afterThrow');
	}

	public function denials(): void
	{
		if ($this->flag) {
			$this->deny();
		}

		mark('afterDeny');
	}

	public function loops(): void
	{
		foreach ($this->items as $item) {
			mark('inLoop');
			if ($item > 1) {
				break;
			}
		}

		do {
			mark('inDo');
		} while ($this->flag);
	}

	public function tries(): void
	{
		try {
			mark('inTry');
		} catch (Throwable $e) {
			mark('inCatch');
		} finally {
			mark('inFinally');
		}
	}

	public function switches(int $x): void
	{
		switch ($x) {
			case 1:
				mark('one');
				// falls through
			case 2:
				mark('two');

				break;
			default:
				mark('other');
		}
	}

	public function recursion(): void
	{
		$this->recursion();
		$this->hook();
		self::lexical();
		mark('recursed');
	}

	abstract protected function hook(): void;

	protected function deny(): void
	{
		mark('denied');
	}

	protected function helper(): void
	{
		mark('helped');
	}

	protected function other(): void
	{
		mark('otherHelped');
	}

	protected static function lexical(): void
	{
		mark('baseLexical');
	}

	/**
	 * @param mixed $traced
	 * @param mixed $unknown
	 */
	public function opaque($traced, $unknown, callable $callback, string $plain): void
	{
		$unknown->call($traced);
		$callback($traced);
		$unknown->call($plain);
		ComposerOutside::followed($traced);
		ComposerOutside::modelled($traced);
		ComposerOutside::followed($plain);
		$this->byReference($traced);
		$this->collected($traced);
		Closure::fromCallable($traced);
		ComposerOutside::chain1($traced);
		$unknown->later(static function (): void {
			mark('inCallback');
		});
	}

	/**
	 * @param mixed ...$values
	 */
	private function collected(...$values): void
	{
	}

	/**
	 * @param mixed $value
	 */
	private function byReference(&$value): void
	{
		mark('byReferenceEntered');
	}

	/**
	 * @param list<int> $items
	 */
	public function values(array $items): void
	{
		$made = new stdClass();
		$alias = $made;
		mark('alias', $alias);
		mark('returned', $this->give($alias));
		$replaced = $made;
		$replaced = 1;
		mark('replaced', $replaced);
		$carried = null;
		foreach ($items as $item) {
			mark('carried', $carried);
			$carried = $made;
		}
	}

	private function give(object $value): object
	{
		return $value;
	}

	public function fields(): void
	{
		$made = new stdClass();
		$made->self = $made;
		mark('field', $made->self);
	}

	/**
	 * @param mixed $value
	 */
	public function calledBack($value): void
	{
		mark('calledBack', ComposerOutside::modelled($value));
	}

	protected function factory(object $given): object
	{
		mark('given', $given);

		return $given;
	}

	/**
	 * @param mixed $value
	 */
	public function bodiless($value): void
	{
		mark('bodiless', ComposerBodiless::modelled($value));
	}

	/**
	 * @param mixed $value
	 */
	public function constructed($value): void
	{
		mark('constructed', ComposerOutside::constructed($value));
	}

	/**
	 * @param mixed $value
	 */
	public function undeclared($value): void
	{
		// @phpstan-ignore method.notFound
		mark('undeclared', $this->notDeclared($value));
	}

	public function boundClosure(): void
	{
		$row = static function ($first, $second): void {
			mark('first', $first);
			mark('second', $second);
		};
	}

	public function invokedParameter(): void
	{
		$this->runNow(static function (): void {
			mark('ranNow');
		});
		$this->runMaybe(static function (): void {
			mark('ranMaybe');
		});
	}

	/**
	 * @param callable(): void $callback
	 */
	private function runNow(callable $callback): void
	{
		$callback();
	}

	/**
	 * @param callable(): void $callback
	 */
	private function runMaybe(callable $callback): void
	{
		if ($this->flag) {
			$callback = static function (): void {
			};
		}

		$callback();
	}

	public function callSiteAllocations(): void
	{
		$first = $this->product();
		$second = $this->product();
		mark('twoCalls', $this->flag ? $first : $second);
		mark('oneCall', $this->flag ? $first : $first);
		mark('nested', $this->flag ? $this->wrapped() : $this->wrapped());
		mark('recursive', $this->products(3));
	}

	private function product(): ComposerProduct
	{
		return new ComposerProduct();
	}

	private function wrapped(): ComposerProduct
	{
		return $this->product();
	}

	private function products(int $left): ComposerProduct
	{
		return $left === 0 ? new ComposerProduct() : $this->products($left - 1);
	}

	public function unknownObjects(): void
	{
		$held = new ComposerProduct();
		if ($this->flag) {
			$held = $this->elsewhere();
		}

		mark('joined', $held);
		$looped = new ComposerProduct();
		foreach ($this->unread() as $looped) {
			mark('inLoop', $looped);
		}

		mark('afterLoop', $looped);
		mark('returned', $this->either());
		$scalar = 1;
		mark('scalar', $scalar);
	}

	private function either(): object
	{
		if ($this->flag) {
			return $this->elsewhere();
		}

		return new ComposerProduct();
	}

	private function elsewhere(): object
	{
		return ComposerOutside::make();
	}

	/**
	 * @return list<object>
	 */
	private function unread(): array
	{
		return ComposerOutside::items();
	}

}
