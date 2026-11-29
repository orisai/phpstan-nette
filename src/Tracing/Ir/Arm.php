<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr;

// One arm of a branch: taken when every earlier arm's condition is false and its own is true (none: always - in an
// expression branch, maybe). Its test (an `elseif` condition, a `case` or a `match` arm's condition) runs only on the
// paths no earlier arm took. A switch case without a break falls through into the next arm.
/**
 * @internal
 */
final class Arm
{

	private ?Expr $condition;

	/** @var list<Node> */
	private array $body;

	private bool $fallsThrough;

	/** @var list<Node> */
	private array $test;

	/**
	 * @param list<Node> $body
	 * @param list<Node> $test
	 */
	public function __construct(?Expr $condition, array $body, bool $fallsThrough = false, array $test = [])
	{
		$this->condition = $condition;
		$this->body = $body;
		$this->fallsThrough = $fallsThrough;
		$this->test = $test;
	}

	/**
	 * @return list<Node>
	 */
	public function getTest(): array
	{
		return $this->test;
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
