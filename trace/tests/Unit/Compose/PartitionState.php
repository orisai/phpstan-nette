<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Compose;

use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\PartitionedState;
use function assert;

final class PartitionState implements PartitionedState
{

	public string $part;

	public bool $apart = false;

	public function __construct(string $part)
	{
		$this->part = $part;
	}

	public function partition(): string
	{
		return $this->part;
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);

		return $this;
	}

	public function joinedApart(DomainState $other, string $reason): DomainState
	{
		$joined = new self('');
		$joined->apart = true;

		return $joined;
	}

}
