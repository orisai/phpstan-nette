<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

/**
 * The outcome of walking a component-name path through a FormShape (ShapePath::walk()); only OUTCOME_LEAF and
 * OUTCOME_REPLICATOR carry something resolvable, every other outcome is a path the shape cannot follow.
 */
final class ComponentPathWalk
{

	/**
	 * Every intermediate segment was a container the walk descended through; getShape() holds the
	 * container the leaf lives in and getSegment() the leaf name.
	 */
	public const OUTCOME_LEAF = 'leaf';

	/**
	 * The walk reached a replicator and stops there; getShape() holds the shape the replicator lives in,
	 * getSegment() its name and getReplicatorHop() the replicator with every segment after it.
	 */
	public const OUTCOME_REPLICATOR = 'replicator';

	/** An intermediate segment appears in no channel of getShape() at all. */
	public const OUTCOME_MISSING = 'missing';

	/**
	 * An intermediate segment is a known child but not a traversable one: a slot, or a componentTypes-only entry.
	 */
	public const OUTCOME_NOT_CONTAINER = 'notContainer';

	/**
	 * $requireDefinitePresence only: an intermediate container/replicator whose presence is not
	 * Certainty::HAPPENS. A hop through a component that may not be attached is not a proven path.
	 */
	public const OUTCOME_MAYBE_PRESENT = 'maybePresent';

	/**
	 * A segment of a multi-segment path failing Container::NameRegexp (an empty one included): a proven runtime
	 * failure, unlike every other stopping outcome.
	 */
	public const OUTCOME_INVALID_NAME = 'invalidName';

	/** @var self::OUTCOME_* */
	private string $outcome;

	private FormShape $shape;

	private string $segment;

	private ?ReplicatorShape $replicator;

	/** @var list<string> */
	private array $remainder;

	/**
	 * @param self::OUTCOME_* $outcome
	 * @param list<string> $remainder
	 */
	private function __construct(
		string $outcome,
		FormShape $shape,
		string $segment,
		?ReplicatorShape $replicator,
		array $remainder
	)
	{
		$this->outcome = $outcome;
		$this->shape = $shape;
		$this->segment = $segment;
		$this->replicator = $replicator;
		$this->remainder = $remainder;
	}

	public static function leaf(FormShape $shape, string $leaf): self
	{
		return new self(self::OUTCOME_LEAF, $shape, $leaf, null, []);
	}

	/**
	 * @param list<string> $remainder
	 */
	public static function replicator(
		FormShape $shape,
		string $replicatorName,
		ReplicatorShape $replicator,
		array $remainder
	): self
	{
		return new self(
			self::OUTCOME_REPLICATOR,
			$shape,
			$replicatorName,
			$replicator,
			$remainder,
		);
	}

	/**
	 * @param self::OUTCOME_* $outcome
	 */
	public static function stopped(string $outcome, FormShape $shape, string $segment): self
	{
		return new self($outcome, $shape, $segment, null, []);
	}

	/**
	 * @return self::OUTCOME_*
	 */
	public function getOutcome(): string
	{
		return $this->outcome;
	}

	public function isLeaf(): bool
	{
		return $this->outcome === self::OUTCOME_LEAF;
	}

	/**
	 * The leaf's own container for OUTCOME_LEAF, the shape holding the replicator for OUTCOME_REPLICATOR,
	 * the shape the offending segment was looked up in otherwise.
	 */
	public function getShape(): FormShape
	{
		return $this->shape;
	}

	/**
	 * The leaf name for OUTCOME_LEAF, the segment the walk stopped at otherwise (the replicator's name in
	 * getShape() for OUTCOME_REPLICATOR).
	 */
	public function getSegment(): string
	{
		return $this->segment;
	}

	/**
	 * @return array{ReplicatorShape, non-empty-list<string>}|null the replicator and every segment after it for
	 *     OUTCOME_REPLICATOR, null for every other outcome
	 */
	public function getReplicatorHop(): ?array
	{
		if ($this->replicator === null || $this->remainder === []) {
			return null;
		}

		return [$this->replicator, $this->remainder];
	}

}
