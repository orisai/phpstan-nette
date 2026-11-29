<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;

// A property read or written by name, where a hook of the property, when it has one, runs: a write with the value
// assigned (none for a compound assignment, which reads the property first).
/**
 * @internal
 */
final class PropertyAccess implements Node
{

	/** @var PropertyFetch|NullsafePropertyFetch */
	private $fetch;

	private bool $write;

	private ?Expr $value;

	/**
	 * @param PropertyFetch|NullsafePropertyFetch $fetch
	 */
	public function __construct($fetch, bool $write, ?Expr $value = null)
	{
		$this->fetch = $fetch;
		$this->write = $write;
		$this->value = $value;
	}

	/**
	 * @return PropertyFetch|NullsafePropertyFetch
	 */
	public function getFetch()
	{
		return $this->fetch;
	}

	public function isWrite(): bool
	{
		return $this->write;
	}

	public function getValue(): ?Expr
	{
		return $this->value;
	}

}
