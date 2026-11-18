<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

// A domain state that asks for every way into a block: a loop body runs again until its entry covers what a run leaves
// for the next one, and a catch starts from the paths after every statement and call of its try as well.
interface ConvergingState extends DomainState
{

	// True when joining the other state into this one changes nothing.
	public function covers(DomainState $other): bool;

}
