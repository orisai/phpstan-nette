<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing;

use Closure;
use function is_file;
use function strpos;

// Where first-party code ends: a body inside the first-party paths is entered and may be reported on; a body
// outside them is followed only when a traced value flows into it and no tested model answers for it, and nothing
// in it is ever reported.
final class VendorBoundary
{

	/** @var Closure(string): bool */
	private Closure $isFirstParty;

	/** @var array<string, bool> */
	private array $firstParty = [];

	/** @var array<string, bool> */
	private array $readable = [];

	/**
	 * @param Closure(string): bool $isFirstParty
	 */
	public function __construct(Closure $isFirstParty)
	{
		$this->isFirstParty = $isFirstParty;
	}

	public function isFirstParty(string $file): bool
	{
		return $this->firstParty[$file] ??= ($this->isFirstParty)($file);
	}

	// A file whose source can be parsed: not code evaluated at runtime, and present on the disk.
	public function isReadable(string $file): bool
	{
		return $this->readable[$file] ??= strpos($file, "eval()'d code") === false && is_file($file);
	}

}
