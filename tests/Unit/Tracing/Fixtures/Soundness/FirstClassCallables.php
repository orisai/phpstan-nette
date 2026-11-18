<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use LogicException;
use function strlen;

final class FirstClassCallables
{

	public function createdOnly(): void
	{
		$callback = $this->helper(...);
		$static = self::helperStatic(...);
		$function = strlen(...);
		mark('afterCreating');
	}

	public function invokedInPlace(): void
	{
		$this->helper(...)(new Traced());
		mark('afterInvoking');
	}

	public function invokedThroughALocal(): void
	{
		$callback = $this->helper(...);
		$callback(new Traced());
	}

	public function handedToACall(): void
	{
		$this->keep(self::helperStatic(...));
	}

	public function invokedAfterItsEffectIsRead(): void
	{
		$callback = $this->helper(...);
		mark('beforeInvoking');
		$callback(new Traced());
	}

	public function stopping(): never
	{
		mark('stopped');

		throw new LogicException();
	}

	public function createdBeforeAStop(): void
	{
		$stop = $this->stopping(...);
		mark('afterCreatingAStop');
	}

	/**
	 * @param mixed $value
	 */
	private function helper($value = null): void
	{
		mark('helper', $value);
	}

	private static function helperStatic(): void
	{
		mark('helperStatic');
	}

	private function keep(callable $callback): void
	{
		mark('kept');
	}

}
