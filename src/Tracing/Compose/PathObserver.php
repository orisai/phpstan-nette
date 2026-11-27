<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Stmt;

// Watches the paths of a trace without changing them: a domain answering for a program point (a read inside a body)
// keeps the states reaching it.
interface PathObserver
{

	// A path reaching a statement without control flow of its own, or a call, before it runs.

	/**
	 * @param Stmt|CallLike $node
	 */
	public function reached($node, Frame $frame, PathState $state): void;

	// A path leaving a body - returning by its end or a return, or by a throw or an exit - its locals still held.
	public function left(Frame $frame, PathState $state, bool $returning): void;

}
