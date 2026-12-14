<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

/**
 * What the paths reaching one parent accessor call say of its receiver: detached on every one of them, detached on some
 * (and why not on all), or on none.
 */
final class AttachmentVerdict
{

	public const NOT_DETACHED = 0;

	public const DETACHED = 1;

	/**
	 * Attached on some path joined into one reaching the call.
	 */
	public const ATTACHED = AttachmentTraceState::ATTACHED;

	/**
	 * Handed to or reachable by code the trace does not read.
	 */
	public const UNKNOWN = AttachmentTraceState::UNKNOWN;

	/**
	 * The receiver may be another object than the detached one.
	 */
	public const OTHER = 16;

	/**
	 * Another path reaches the call with a receiver that is not detached.
	 */
	public const SOME_PATHS = 32;

	private int $reasons = 0;

	private bool $detached = false;

	private bool $everywhere = true;

	/**
	 * @param int $outcome the outcome of one path: NOT_DETACHED, DETACHED, or the reasons it is only possibly detached
	 */
	public function withPath(int $outcome): self
	{
		$verdict = clone $this;
		if ($outcome === self::NOT_DETACHED) {
			$verdict->everywhere = false;
		} else {
			$verdict->detached = true;
			$verdict->reasons |= $outcome & ~self::DETACHED;
		}

		return $verdict;
	}

	public function isCertain(): bool
	{
		return $this->detached && $this->everywhere && $this->reasons === 0;
	}

	public function isPossible(): bool
	{
		return $this->detached;
	}

	public function getReasons(): int
	{
		return $this->reasons | ($this->detached && !$this->everywhere ? self::SOME_PATHS : 0);
	}

}
