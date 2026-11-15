<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing;

use Closure;
use function strtolower;

// Where tracing stops: a body outside the first-party paths is not entered, unless the follow table names its
// method - such a body is read for what it builds on the traced object, and nothing in it is ever reported. The
// table is the library's own: vendor classes whose bodies decide what an application subclass renders.
final class VendorBoundary
{

	/** @var Closure(string): bool */
	private Closure $isFirstParty;

	/** @var array<string, true> */
	private array $follow = [];

	/** @var array<string, bool> */
	private array $firstParty = [];

	/**
	 * @param Closure(string): bool $isFirstParty
	 * @param list<array{string, string}> $follow
	 */
	public function __construct(Closure $isFirstParty, array $follow = [])
	{
		$this->isFirstParty = $isFirstParty;
		foreach ($follow as [$class, $method]) {
			$this->follow[strtolower($class) . '::' . strtolower($method)] = true;
		}
	}

	public function isFirstParty(string $file): bool
	{
		return $this->firstParty[$file] ??= ($this->isFirstParty)($file);
	}

	public function enters(string $file, string $declaringClass, string $method): bool
	{
		return $this->isFirstParty($file)
			|| isset($this->follow[strtolower($declaringClass) . '::' . strtolower($method)]);
	}

}
