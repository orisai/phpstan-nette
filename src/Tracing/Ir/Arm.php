<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr;

// One arm of a branch: taken when every earlier arm's condition is false and its own is true (none: always - in an
// expression branch, maybe). A switch case without a break falls through into the next arm.
final class Arm
{

	private ?Expr $condition;

	/** @var list<Node> */
	private array $body;

	private bool $fallsThrough;

	/**
	 * @param list<Node> $body
	 */
	public function __construct(?Expr $condition, array $body, bool $fallsThrough = false)
	{
		$this->condition = $condition;
		$this->body = $body;
		$this->fallsThrough = $fallsThrough;
	}

	public function getCondition(): ?Expr
	{
		return $this->condition;
	}

	/**
	 * @return list<Node>
	 */
	public function getBody(): array
	{
		return $this->body;
	}

	public function fallsThrough(): bool
	{
		return $this->fallsThrough;
	}

}
