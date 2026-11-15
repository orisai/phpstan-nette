<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Nette;

use Closure;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\PathState;

// One of the bodies a request may run while processing its signal: a handle<Signal>() method or a callback a
// form event fires. At most one runs, and a request without a signal runs none.
final class SignalArm
{

	private string $reason;

	/** @var Closure(list<PathState>): Flow */
	private Closure $run;

	/**
	 * @param Closure(list<PathState>): Flow $run
	 */
	public function __construct(string $reason, Closure $run)
	{
		$this->reason = $reason;
		$this->run = $run;
	}

	public function getReason(): string
	{
		return $this->reason;
	}

	/**
	 * @param list<PathState> $states
	 */
	public function run(array $states): Flow
	{
		return ($this->run)($states);
	}

}
