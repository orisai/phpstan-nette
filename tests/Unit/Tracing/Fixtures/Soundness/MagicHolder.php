<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<int, mixed>
 */
final class MagicHolder implements Countable, IteratorAggregate, ArrayAccess
{

	public function __construct(
		private Traced $held,
	)
	{
	}

	public function __toString(): string
	{
		mark('toString', $this->held);

		return '';
	}

	public function count(): int
	{
		mark('count', $this->held);

		return 0;
	}

	public function getIterator(): Traversable
	{
		mark('iterator', $this->held);

		return new ArrayIterator([]);
	}

	public function offsetExists(mixed $offset): bool
	{
		mark('offsetExists', $this->held);

		return true;
	}

	public function offsetGet(mixed $offset): mixed
	{
		mark('offsetGet', $this->held);

		return null;
	}

	public function offsetSet(mixed $offset, mixed $value): void
	{
		mark('offsetSet', $this->held);
	}

	public function offsetUnset(mixed $offset): void
	{
		mark('offsetUnset', $this->held);
	}

	public function __get(string $name): mixed
	{
		mark('get', $this->held);

		return null;
	}

	public function __set(string $name, mixed $value): void
	{
		mark('set', $this->held);
	}

	public function __isset(string $name): bool
	{
		mark('isset', $this->held);

		return false;
	}

	public function __call(string $name, array $arguments): mixed
	{
		mark('call', $this->held);

		return null;
	}

}
