<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\PartitionedState;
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
