<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\PathObserver;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Stmt;

// The paths of one trace reaching each statement and call of a body and leaving it, with the activation whose locals
// they hold there. A closure's body is left out: the trace runs a stored callback where it is stored, not where Nette
// fires it.
final class BodyPositions implements PathObserver
{

	private string $file;

	private int $node;

	private int $start;

	private int $end;

	/** @var array<string, array{int, int, list<array{string, PathState}>, Stmt|CallLike}> */
	private array $reached = [];

	/** @var list<array{string, PathState}> */
	private array $returned = [];

	/** @var list<array{string, PathState}> */
	private array $thrown = [];

	// The body is the function-like starting at the node offset (-1 for a script's synthetic node), its statements
	// between the two offsets.
	public function __construct(string $file, int $node, int $start, int $end)
	{
		$this->file = $file;
		$this->node = $node;
		$this->start = $start;
		$this->end = $end;
	}

	/**
	 * @param Stmt|CallLike $node
	 */
	public function reached($node, Frame $frame, PathState $state): void
	{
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

		$key = $start . ':' . $end;
		$this->reached[$key] ??= [$start, $end, [], $node];
		$this->reached[$key][2][] = [$frame->activation(), $state];
	}

	public function left(Frame $frame, PathState $state, bool $returning): void
	{
		if ($frame->getFile() !== $this->file || $frame->getNode()->getStartFilePos() !== $this->node) {
			return;
		}

		if ($returning) {
			$this->returned[] = [$frame->activation(), $state];
		} else {
			$this->thrown[] = [$frame->activation(), $state];
		}
	}

	// The innermost statement or call holding the offset with the paths reaching it, null where no traced path reaches one.

	/**
	 * @return array{Stmt|CallLike, list<array{string, PathState}>}|null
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

	// Whether no path returns from the body and some path leaves it otherwise (a read throwing on every path).
	public function onlyThrows(): bool
	{
		return $this->returned === [] && $this->thrown !== [];
	}

	// The paths returning from the body; where none does, those leaving it otherwise (a read throwing on every path).

	/**
	 * @return list<array{string, PathState}>
	 */
	public function getLeft(): array
	{
		return $this->returned === [] ? $this->thrown : $this->returned;
	}

}
