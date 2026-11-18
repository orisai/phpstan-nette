<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use Generator;
use function iterator_to_array;

final class Generators
{

	public function iteratedInPlace(): void
	{
		foreach ($this->rows(new Traced()) as $row) {
			mark('inLoop');
		}

		mark('afterLoop');
	}

	public function notIterated(): void
	{
		$rows = $this->rows(new Traced());
		mark('afterCall');
	}

	public function discarded(): void
	{
		$this->rows(new Traced());
	}

	public function delegated(): Generator
	{
		yield from $this->rows(new Traced());
	}

	public function toArray(): void
	{
		iterator_to_array($this->rows(new Traced()));
	}

	public function closureGenerator(): void
	{
		$traced = new Traced();
		$generate = function () use ($traced): Generator {
			mark('inClosure', $traced);

			yield 1;
		};
		$generator = $generate();
	}

	/**
	 * @param mixed $value
	 * @return Generator<int>
	 */
	private function rows($value): Generator
	{
		mark('beforeYield', $value);

		yield 1;

		mark('afterYield');

		return $value;
	}

}
