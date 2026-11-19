<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function array_keys;
use function array_values;
use function count;

// The paths leaving a piece of code, by how they leave it: running on, returning, throwing, exiting, breaking
// out of or continuing a loop, or aborted by a domain's terminating call (`abort:<kind>`). Paths leaving the same
// way with the same path variables join.
final class Flow
{

	public const NEXT = 'next';

	public const RETURN = 'return';

	public const THROW = 'throw';

	public const EXIT = 'exit';

	public const ABORT_PREFIX = 'abort:';

	// The most paths of different partitions (PartitionedState) one way out with the same path variables keeps
	// apart; a further one joins them all into one.
	public const MAX_PARTITIONS = 8;

	/** @var array<string, array<string, PathState>> */
	private array $buckets = [];

	/** @var array<string, array<string, array<string, true>>> */
	private array $partitions = [];

	/**
	 * @param list<PathState> $states
	 */
	public static function of(array $states): self
	{
		$flow = new self();
		foreach ($states as $state) {
			$flow->add(self::NEXT, $state, '');
		}

		return $flow;
	}

	public function add(string $bucket, PathState $state, string $reason): void
	{
		$key = $state->key();
		$existing = $this->buckets[$bucket][$key] ?? null;
		if ($existing !== null) {
			$this->buckets[$bucket][$key] = $existing->joinedWith($state, $reason);

			return;
		}

		$vars = $state->varsKey();
		if ($key === $vars) {
			$this->buckets[$bucket][$key] = $state;

			return;
		}

		$this->partitions[$bucket][$vars][$key] = true;
		if (count($this->partitions[$bucket][$vars]) <= self::MAX_PARTITIONS) {
			$this->buckets[$bucket][$key] = $state;

			return;
		}

		// Past the bound every path of these variables joins one: the partition of the joined state is its own.
		$joined = $state;
		foreach ($this->partitions[$bucket][$vars] as $partition => $_) {
			$kept = $this->buckets[$bucket][$partition] ?? null;
			if ($kept !== null) {
				unset($this->buckets[$bucket][$partition]);
				$joined = $joined->joinedApart($kept, $reason);
			}
		}

		unset($this->partitions[$bucket][$vars]);
		$this->add($bucket, $joined, $reason);
	}

	/**
	 * @param list<PathState> $states
	 */
	public function addAll(string $bucket, array $states, string $reason): void
	{
		foreach ($states as $state) {
			$this->add($bucket, $state, $reason);
		}
	}

	/**
	 * @return list<PathState>
	 */
	public function states(string $bucket): array
	{
		return array_values($this->buckets[$bucket] ?? []);
	}

	/**
	 * @return list<string>
	 */
	public function buckets(): array
	{
		return array_keys($this->buckets);
	}

	public function take(string $bucket): void
	{
		unset($this->buckets[$bucket]);
	}

	// The flow with every path mapped, each staying in its bucket.

	/**
	 * @param callable(PathState): PathState $map
	 */
	public function mapped(callable $map): self
	{
		$mapped = new self();
		foreach ($this->buckets as $bucket => $states) {
			foreach ($states as $state) {
				$mapped->add($bucket, $map($state), '');
			}
		}

		return $mapped;
	}

	// Every path of $other joins this flow under the same bucket.
	public function absorb(self $other, string $reason): void
	{
		foreach ($other->buckets as $bucket => $states) {
			foreach ($states as $state) {
				$this->add($bucket, $state, $reason);
			}
		}
	}

	// Every path of $other except those running on joins this flow under the same bucket.
	public function absorbExits(self $other, string $reason): void
	{
		foreach ($other->buckets as $bucket => $states) {
			if ($bucket === self::NEXT) {
				continue;
			}

			foreach ($states as $state) {
				$this->add($bucket, $state, $reason);
			}
		}
	}

}
