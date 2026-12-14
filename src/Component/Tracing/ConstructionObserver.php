<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathObserver;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\Values;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use function assert;

/**
 * What a construction traced by AttachmentTracer::construction() runs: the statements and calls reached in every body,
 * by file, and whether the object created escapes, at the statement after the construction, on some path.
 */
final class ConstructionObserver implements PathObserver
{

	private Stmt $after;

	private string $holder;

	private AttachmentTraceHooks $hooks;

	/** @var array<string, list<array{int, int}>> */
	private array $reached = [];

	private bool $escaped = false;

	public function __construct(Stmt $after, string $holder, AttachmentTraceHooks $hooks)
	{
		$this->after = $after;
		$this->holder = $holder;
		$this->hooks = $hooks;
	}

	public function reached($node, Frame $frame, PathState $state): void
	{
		if ($node === $this->after) {
			$domain = $state->getDomain();
			assert($domain instanceof AttachmentTraceState);
			foreach (Values::of(new Variable($this->holder), $frame, $state, $this->hooks) as $object => $_) {
				if (((int) $domain->attachment($object) & AttachmentTraceState::ESCAPED) !== 0) {
					$this->escaped = true;
				}
			}

			return;
		}

		$this->reached[$frame->getFile()][] = [$node->getStartFilePos(), $node->getEndFilePos()];
	}

	public function left(Frame $frame, PathState $state, bool $returning): void
	{
		// what a body leaves is not asked
	}

	/**
	 * @return array<string, list<array{int, int}>>
	 */
	public function getReached(): array
	{
		return $this->reached;
	}

	public function hasEscaped(): bool
	{
		return $this->escaped;
	}

}
