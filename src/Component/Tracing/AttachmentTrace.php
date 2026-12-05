<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PhpParser\Node\Expr;

// The parent accessor calls of one traced body, by position, what each read of a named child in it finds, what each
// clone in it copies, and the files the trace read.
final class AttachmentTrace
{

	/** @var array<int, AttachmentVerdict> */
	private array $verdicts;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, array{Certainty::*, list<string>, bool}> */
	private array $reads;

	/** @var array<string, array{non-empty-list<string>, list<string>}|null> */
	private array $clones;

	/**
	 * @param array<int, AttachmentVerdict> $verdicts
	 * @param list<string> $readFiles
	 * @param array<string, array{Certainty::*, list<string>, bool}> $reads
	 * @param array<string, array{non-empty-list<string>, list<string>}|null> $clones
	 */
	public function __construct(array $verdicts, array $readFiles, array $reads = [], array $clones = [])
	{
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

	// Whether the receiver holds the child once the read has run, on every path reaching it, the reasons it may hold
	// children the trace does not name, and whether the receiver is the traced object alone.

	/**
	 * @return array{Certainty::*, list<string>, bool}|null
	 */
	public function readAt(Expr $receiver, string $name): ?array
	{
		return $this->reads[self::readKey($receiver, $name)] ?? null;
	}

	// The classes of the forms containers attached to every object a clone copies, on every path reaching it, directly
	// or under children, and the classes of those children; null where a path may copy none.

	/**
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	public function formsClonedAt(Expr $operation): ?array
	{
		return $this->clones[self::cloneKey($operation)] ?? null;
	}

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

}
