<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

use PhpParser\Node\Expr\Include_;

// An include expression as the trace meets it: the file it is written in, its line and the byte offset of the include
// expression in that file (where the `include` keyword starts), its kind, and whether it runs in the file's top-level
// code rather than in a function, a method or a closure.
final class IncludeSite
{

	private string $file;

	private int $line;

	private int $position;

	private int $type;

	private bool $topLevel;

	public function __construct(string $file, int $line, int $position, int $type, bool $topLevel)
	{
		$this->file = $file;
		$this->line = $line;
		$this->position = $position;
		$this->type = $type;
		$this->topLevel = $topLevel;
	}

	public function getFile(): string
	{
		return $this->file;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	public function getPosition(): int
	{
		return $this->position;
	}

	// Include_::TYPE_INCLUDE, TYPE_INCLUDE_ONCE, TYPE_REQUIRE or TYPE_REQUIRE_ONCE.
	public function getType(): int
	{
		return $this->type;
	}

	public function isOnce(): bool
	{
		return $this->type === Include_::TYPE_INCLUDE_ONCE || $this->type === Include_::TYPE_REQUIRE_ONCE;
	}

	public function isTopLevel(): bool
	{
		return $this->topLevel;
	}

	public function key(): string
	{
		return $this->file . ':' . $this->position;
	}

}
