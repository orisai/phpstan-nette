<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt;

/**
 * The runs of the closures written in one body, as the trace of the body meets them: the paths reaching each statement
 * and call of a run certainly in place.
 *
 * @phpstan-type Reached array{int, int, list<array{string, PathState}>, Stmt|CallLike}
 */
final class ClosureRuns
{

	private string $file;

	private int $node;

	private int $start;

	private int $end;

	/** @var array<int, array<string, Frame>> by the closure's start offset and the activation */
	private array $runs = [];

	/** @var array<string, array<string, Reached>> by activation and span */
	private array $reached = [];

	/** @var array<string, list<PathState>> by the activation of a run in place and of each body running around it */
	private array $returned = [];

	/** @var array<string, true> the spans of the calls a closure ran as an arm of */
	private array $handed = [];

	/**
	 * @param int $node the start offset of the body's function-like
	 * @param int $start the offset the body's statements start at
	 * @param int $end the offset the body's statements end at
	 */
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
		if (!$this->ran($frame) || !$frame->isInPlace()) {
			return;
		}

		$activation = $frame->activation();
		$start = $node->getStartFilePos();
		$end = $node->getEndFilePos();
		$key = $start . ':' . $end;
		$this->reached[$activation][$key] ??= [$start, $end, [], $node];
		$this->reached[$activation][$key][2][] = [$activation, $state];
	}

	public function left(Frame $frame, PathState $state, bool $returning): void
	{
		$this->ran($frame);
		if ($returning && isset($this->returned[$frame->activation()])) {
			$this->returned[$frame->activation()][] = $state;
		}
	}

	/**
	 * The paths reaching the innermost statement or call of a closure holding the offset, over its runs in place, with
	 * those a further run of the closure may start from.
	 *
	 * @param int $closure the start offset of the innermost closure holding the offset
	 * @param array<int, ClosureUses> $uses by the closure's start offset
	 * @return array{Stmt|CallLike, list<array{string, PathState}>, bool}|null whether the closure runs nowhere else, null
	 *     where no run in place reaches the offset
	 */
	public function at(int $closure, int $offset, string $variable, array $uses): ?array
	{
		$node = null;
		$paths = [];
		foreach ($this->runs[$closure] ?? [] as $activation => $run) {
			$best = $this->isInPlace($run) ? $this->innermost($activation, $offset) : null;
			if ($best === null) {
				continue;
			}

			$node = $best[3];
			$held = [];
			foreach ($best[2] as [, $state]) {
				$paths[] = [$activation, $state];
				$held += $state->local($activation, $variable);
			}

			// A callback runs again on what its last run left, holding the same captured object.
			foreach ($this->around($run) as $frame) {
				if ($frame->getHandedTo() === null && !$this->isRecursive($frame, $uses)) {
					continue;
				}

				foreach ($this->returned[$frame->activation()] as $state) {
					$paths[] = [$activation, $state->withLocal($activation, $variable, $held)];
				}
			}
		}

		return $node === null ? null : [$node, $paths, !$this->isKept($closure, $uses)];
	}

	/**
	 * Whether the frame runs a closure written in the body, which is noted.
	 */
	private function ran(Frame $frame): bool
	{
		$closure = $frame->getNode();
		$start = $closure->getStartFilePos();
		if (
			(!$closure instanceof Closure && !$closure instanceof ArrowFunction)
			|| $frame->getCreation() === null
			|| $frame->getFile() !== $this->file
			|| $start < $this->start
			|| $closure->getEndFilePos() > $this->end
		) {
			return false;
		}

		if (isset($this->runs[$start][$frame->activation()])) {
			return true;
		}

		$this->runs[$start][$frame->activation()] = $frame;
		foreach ($frame->isInPlace() ? $this->around($frame) : [] as $around) {
			$this->returned[$around->activation()] ??= [];
		}

		$handedTo = $frame->getHandedTo();
		if ($handedTo !== null) {
			$this->handed[ClosureUses::span($handedTo)] = true;
		}

		return true;
	}

	/**
	 * Whether the run happens where the body stands: every closure it is nested in runs in place too, and it is not the
	 * arm of a call whose body the trace follows to the invocation.
	 */
	private function isInPlace(Frame $run): bool
	{
		$creation = $run->getCreation();
		if (!$run->isInPlace() || $creation === null || $this->isFollowed($run)) {
			return false;
		}

		$node = $creation->getNode();

		return $node instanceof Closure || $node instanceof ArrowFunction
			? $this->isInPlace($creation)
			: $creation->getFile() === $this->file && $node->getStartFilePos() === $this->node;
	}

	/**
	 * The run and the bodies running around it, up to the one the closures are written in.
	 *
	 * @return list<Frame>
	 */
	private function around(Frame $run): array
	{
		$frames = [];
		for (
			$frame = $run;
			$frame !== null
				&& ($frame->getFile() !== $this->file || $frame->getNode()->getStartFilePos() !== $this->node);
			$frame = $frame->getCaller() ?? $frame->getCreation()
		) {
			$frames[] = $frame;
		}

		return $frames;
	}

	/**
	 * @param array<int, ClosureUses> $uses
	 */
	private function isRecursive(Frame $frame, array $uses): bool
	{
		$start = $frame->getNode()->getStartFilePos();

		return isset($this->runs[$start][$frame->activation()]) && $uses[$start]->isRecursive();
	}

	private function isFollowed(Frame $arm): bool
	{
		$call = $arm->getHandedTo();
		if ($call === null) {
			return false;
		}

		foreach ($this->runs[$arm->getNode()->getStartFilePos()] ?? [] as $run) {
			for ($caller = $run->getCaller(); $caller !== null; $caller = $caller->getCaller()) {
				if ($caller->getCall() === $call) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the closure may also run elsewhere than in place.
	 *
	 * @param array<int, ClosureUses> $uses
	 */
	private function isKept(int $closure, array $uses): bool
	{
		$use = $uses[$closure];
		if ($use->isKept() || ($use->getEnclosing() !== null && $this->isKept($use->getEnclosing(), $uses))) {
			return true;
		}

		foreach ($use->getHandedTo() as $call) {
			if (!isset($this->handed[$call])) {
				return true;
			}
		}

		foreach ($this->runs[$closure] ?? [] as $run) {
			if (!$run->isInPlace()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return Reached|null
	 */
	private function innermost(string $activation, int $offset): ?array
	{
		$best = null;
		foreach ($this->reached[$activation] ?? [] as $reached) {
			if (
				$reached[0] <= $offset
				&& $offset <= $reached[1]
				&& ($best === null || $reached[1] - $reached[0] < $best[1] - $best[0])
			) {
				$best = $reached;
			}
		}

		return $best;
	}

}
