<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing;

use Closure;

// Where tracing stops: a body outside the first-party paths is not entered.
final class VendorBoundary
{

	/** @var Closure(string): bool */
	private Closure $isFirstParty;

	/**
	 * @param Closure(string): bool $isFirstParty
	 */
	public function __construct(Closure $isFirstParty)
	{
		$this->isFirstParty = $isFirstParty;
	}

	public function isFirstParty(string $file): bool
	{
		return ($this->isFirstParty)($file);
	}

}
