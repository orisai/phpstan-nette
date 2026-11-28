<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Ir\Node;
use PhpParser\Node\Expr\CallLike;

// Watches how a trace resolves its calls and splits its paths, for a debugging dump of the trace (Debug\TraceDump). A
// trace records only when asked: without a recorder the composer does no work for it.
interface TraceRecorder
{

	// A body the trace enters, through the frame's call when it has one; $model is the file of the model run in place of
	// the body.
	public function entered(Frame $frame, ?string $model): void;

	// A call of a body already running on the path, which the trace does not enter again.
	public function recursionCut(string $callee, ?CallLike $call): void;

	// A path entering ($entering) or leaving an arm of a branch, or the body of a loop ($arm null).
	public function block(Node $node, ?int $arm, bool $entering, Frame $frame, PathState $state): PathState;

}
