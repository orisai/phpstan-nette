<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathObserver;
use OriPhpstan\Trace\Compose\PathState;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;

/**
 * The paths of one trace reaching each statement and call of a body and leaving it, with the activation whose locals
 * they hold there; the runs of the closures written in the body are told apart (ClosureRuns).
 */
final class BodyPositions implements PathObserver
{

	private string $file;

	private int $node;

	private int $start;

	private int $end;

	/** @var array<string, array{int, int, list<array{string, PathState}>, Stmt|CallLike}> */
	private array $reached = [];

	/** @var array<string, array{CallLike, list<array{string, PathState}>}> */
	private array $results = [];

	private ClosureRuns $closures;

	/** @var list<array{string, PathState}> */
	private array $returned = [];

	/** @var list<array{string, PathState}> */
	private array $thrown = [];

	/**
	 * @param int $node the start offset of the body's function-like, -1 for a script's synthetic node
	 * @param int $start the offset the body's statements start at
	 * @param int $end the offset the body's statements end at
	 */
	public function __construct(string $file, int $node, int $start, int $end)
	{
		$this->file = $file;
		$this->node = $node;
		$this->start = $start;
		$this->end = $end;
		$this->closures = new ClosureRuns($file, $node, $start, $end);
	}

	/**
	 * @param Stmt|CallLike $node
	 */
	public function reached($node, Frame $frame, PathState $state): void
	{
		$this->closures->reached($node, $frame, $state);
		$start = $node->getStartFilePos();
		$end = $node->getEndFilePos();
		if (
			$start < $this->start
			|| $end > $this->end
			|| $frame->getFile() !== $this->file
			|| $frame->getNode()->getStartFilePos() !== $this->node
		) {
			return;
		}

		$receiver = $node instanceof MethodCall || $node instanceof NullsafeMethodCall ? $node->var : null;
		// A write of an offset of the result is the write's own (`$this->create()['x'] = $control`).
		if (
			$receiver instanceof CallLike
			&& !($node->name instanceof Identifier && $node->name->toLowerString() === 'offsetset')
		) {
			$called = $receiver->getStartFilePos() . ':' . $receiver->getEndFilePos();
			$this->results[$called] ??= [$receiver, []];
			$this->results[$called][1][] = [$frame->activation(), $state];
			// A magic call on the result (an offset read, written, tested or unset) spans the call: the paths reaching
			// it are not the paths reaching the call.
			if ($receiver->getStartFilePos() === $start && $receiver->getEndFilePos() === $end) {
				return;
			}
		}

		$key = $start . ':' . $end;
		$this->reached[$key] ??= [$start, $end, [], $node];
		$this->reached[$key][2][] = [$frame->activation(), $state];
	}

	public function left(Frame $frame, PathState $state, bool $returning): void
	{
		$this->closures->left($frame, $state, $returning);
		if ($frame->getFile() !== $this->file || $frame->getNode()->getStartFilePos() !== $this->node) {
			return;
		}

		if ($returning) {
			$this->returned[] = [$frame->activation(), $state];
		} else {
			$this->thrown[] = [$frame->activation(), $state];
		}
	}

	public function getClosures(): ClosureRuns
	{
		return $this->closures;
	}

	/**
	 * @return array{Stmt|CallLike, list<array{string, PathState}>}|null the innermost statement or call holding the
	 *     offset with the paths reaching it, null where no traced path reaches one
	 */
	public function at(int $offset): ?array
	{
		$best = null;
		foreach ($this->reached as [$start, $end, $states, $node]) {
			if ($start <= $offset && $offset <= $end && ($best === null || $end - $start < $best[1] - $best[0])) {
				$best = [$start, $end, $states, $node];
			}
		}

		return $best === null ? null : [$best[3], $best[2]];
	}

	/**
	 * @return array<string, array{CallLike, list<array{string, PathState}>}> each call a method is called on
	 *     (`$this->create()['x']`, `$this->create()->getValues()`) with the paths reaching the methods called on it
	 */
	public function results(): array
	{
		return $this->results;
	}

	/**
	 * @return list<array{string, PathState}> the paths returning from the body; where none does, those leaving it
	 *     otherwise (a read throwing on every path)
	 */
	public function getLeft(): array
	{
		return $this->returned === [] ? $this->thrown : $this->returned;
	}

}
