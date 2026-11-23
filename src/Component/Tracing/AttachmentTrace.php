<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PhpParser\Node\Expr;

// The parent accessor calls of one traced body, by position, what each read of a named child in it finds, and the files
// the trace read.
final class AttachmentTrace
{

	/** @var array<int, AttachmentVerdict> */
	private array $verdicts;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, array{Certainty::*, list<string>, bool}> */
	private array $reads;

	/**
	 * @param array<int, AttachmentVerdict> $verdicts
	 * @param list<string> $readFiles
	 * @param array<string, array{Certainty::*, list<string>, bool}> $reads
	 */
	public function __construct(array $verdicts, array $readFiles, array $reads = [])
	{
		$this->verdicts = $verdicts;
		$this->readFiles = $readFiles;
		$this->reads = $reads;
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
