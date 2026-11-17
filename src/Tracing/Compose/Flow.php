<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function array_keys;
use function array_values;

// The paths leaving a piece of code, by how they leave it: running on, returning, throwing, exiting, breaking
// out of or continuing a loop, or aborted by a domain's terminating call (`abort:<kind>`). Paths leaving the same
// way with the same lifecycle variables join.
final class Flow
{

	public const NEXT = 'next';

	public const RETURN = 'return';

	public const THROW = 'throw';

	public const EXIT = 'exit';

	public const ABORT_PREFIX = 'abort:';

	/** @var array<string, array<string, PathState>> */
	private array $buckets = [];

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
		$this->buckets[$bucket][$key] = $existing === null ? $state : $existing->joinedWith($state, $reason);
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
