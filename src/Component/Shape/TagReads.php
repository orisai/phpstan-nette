<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node\Expr;

/** What a tag's compiled call reads a component from, for the scope after the call. */
final class TagReads
{

	/** Node attribute with the reads of a call. */
	public const ATTRIBUTE = 'latte.tagReads';

	/** @var list<Expr> */
	private array $receivers;

	/** @var list<Expr> */
	private array $passing;

	private ?string $binds;

	private bool $byOffset;

	/**
	 * @param list<Expr> $receivers
	 * @param list<Expr> $passing
	 */
	public function __construct(array $receivers, array $passing, ?string $binds, bool $byOffset)
	{
		$this->receivers = $receivers;
		$this->passing = $passing;
		$this->binds = $binds;
		$this->byOffset = $byOffset;
	}

	/**
	 * @return list<Expr> every expression that is the container the tag reads its component from
	 */
	public function getReceivers(): array
	{
		return $this->receivers;
	}

	/**
	 * @return list<Expr> those the scope after the tag keeps the component of
	 */
	public function getPassing(): array
	{
		return $this->passing;
	}

	/** The variable the call opens another form or container in. */
	public function getBinds(): ?string
	{
		return $this->binds;
	}

	/** Whether the call reads by offsetGet(), which a class may override, not by getComponent(). */
	public function isByOffset(): bool
	{
		return $this->byOffset;
	}

}
