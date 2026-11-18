<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

// A domain state that keeps paths apart by what it holds, as path variables do: paths with different partitions do
// not join, up to Flow::MAX_PARTITIONS of them per way out and path variables.
interface PartitionedState extends DomainState
{

	public function partition(): string;

	// The state two paths of different partitions join into past the bound: what holds on either, without the
	// correlation the partitions kept.
	public function joinedApart(DomainState $other, string $reason): DomainState;

}
