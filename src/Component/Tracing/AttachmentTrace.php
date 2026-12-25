<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use function array_key_exists;
use function is_string;

/**
 * The parent accessor calls of one traced body, by position, what each read of a named child in it finds, what each
 * clone in it copies, and the files the trace read.
 */
final class AttachmentTrace
{

	/** @var array<int, AttachmentVerdict> */
	private array $verdicts;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, array{Certainty::*, list<string>, bool, bool|null, bool}> */
	private array $reads;

	/** @var array<string, array{non-empty-list<string>, list<string>}|null> */
	private array $clones;

	/** @var list<array{string, string}> */
	private array $valueDependencies;

	/** @var list<string> */
	private array $closedTips;

	private ?RefusedArms $refusedArms;

	/** @var array<string, list<list<array{string|null, list<string>}>>|null> */
	private array $deferred;

	/**
	 * @param array<int, AttachmentVerdict> $verdicts
	 * @param list<string> $readFiles
	 * @param array<string, array{Certainty::*, list<string>, bool, bool|null, bool}> $reads
	 * @param array<string, array{non-empty-list<string>, list<string>}|null> $clones
	 * @param list<array{string, string}> $valueDependencies
	 * @param list<string> $closedTips
	 * @param array<string, list<list<array{string|null, list<string>}>>|null> $deferred
	 */
	public function __construct(
		array $verdicts,
		array $readFiles,
		array $reads = [],
		array $clones = [],
		array $valueDependencies = [],
		array $closedTips = [],
		?RefusedArms $refusedArms = null,
		array $deferred = []
	)
	{
		$this->deferred = $deferred;
		$this->refusedArms = $refusedArms;
		$this->valueDependencies = $valueDependencies;
		$this->closedTips = $closedTips;
		$this->verdicts = $verdicts;
		$this->readFiles = $readFiles;
		$this->reads = $reads;
		$this->clones = $clones;
	}

	public static function cloneKey(Expr $operation): string
	{
		return $operation->getStartFilePos() . ':' . $operation->getEndFilePos();
	}

	public static function readKey(Expr $receiver, string $name): string
	{
		return $receiver->getStartFilePos() . ':' . $receiver->getEndFilePos() . ':' . $name;
	}

	/**
	 * Whether the expression is a local, `$this`, a property of `$this` or a child of either read by literal names:
	 * what the path holds there, with no call evaluated again.
	 */
	public static function holdsValueOf(Expr $expr): bool
	{
		while ($expr instanceof ArrayDimFetch) {
			if (ComponentPath::offsetName($expr->dim) === null) {
				return false;
			}

			$expr = $expr->var;
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->var instanceof Variable && $expr->var->name === 'this' && $expr->name instanceof Identifier;
		}

		return $expr instanceof Variable && is_string($expr->name);
	}

	/**
	 * @return array{Certainty::*, list<string>, bool, bool|null, bool}|null whether the receiver holds the child once the read
	 *   has run on every path, the reasons it may hold children the trace does not name, whether the receiver is the
	 *   traced object alone, whether it creates the child of any name, null where it may be no multiplier the trace
	 *   created, and whether a call the trace read adds or removes a child of the name
	 */
	public function readAt(Expr $receiver, string $name): ?array
	{
		return $this->reads[self::readKey($receiver, $name)] ?? null;
	}

	/**
	 * @return array{non-empty-list<string>, list<string>}|null the classes of the forms containers attached to every
	 *   object the clone copies on every path, directly or under children, and the classes of those children; null
	 *   where a path may copy none
	 */
	public function formsClonedAt(Expr $operation): ?array
	{
		return $this->clones[self::cloneKey($operation)] ?? null;
	}

	/**
	 * For a clone of `$this` not proven on every path, each path reaching it as the alternatives proving it: a name
	 * whose objects must be forms, with the forms the path holds there, or null for a path proven alone.
	 *
	 * @return non-empty-list<list<array{string|null, list<string>}>>|null null where a path proves nothing or every
	 *   path is proven
	 */
	public function deferredAt(Expr $operation): ?array
	{
		$key = self::cloneKey($operation);
		$paths = $this->deferred[$key] ?? null;

		return $paths === null || $paths === [] || ($this->clones[$key] ?? null) !== null ? null : $paths;
	}

	public function reachesClone(Expr $operation): bool
	{
		return array_key_exists(self::cloneKey($operation), $this->clones);
	}

	/**
	 * Whether the node of the traced body lies in an arm the trace proves no path enters.
	 */
	public function isRefused(Node $node): bool
	{
		return $this->refusedArms !== null && $this->refusedArms->holds($node);
	}

	/**
	 * @param int $position the end offset of the call, which no other call of its chain shares
	 */
	public function verdictAt(int $position): ?AttachmentVerdict
	{
		return $this->verdicts[$position] ?? null;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	/**
	 * The class hierarchy values the closed-project answers of the trace rest on.
	 *
	 * @return list<array{string, string}> extension class and key
	 */
	public function getValueDependencies(): array
	{
		return $this->valueDependencies;
	}

	/**
	 * What the closed-project answers of the trace assume, for the tip of a certain finding.
	 *
	 * @return list<string>
	 */
	public function getClosedTips(): array
	{
		return $this->closedTips;
	}

}
