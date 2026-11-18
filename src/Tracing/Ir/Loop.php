<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr;

final class Loop implements Node
{

	/** @var list<Node> */
	private array $body;

	private bool $atLeastOnce;

	/** @var list<string> */
	private array $assigned;

	/** @var array{string, Expr}|null */
	private ?array $element;

	private ?Expr $literal;

	/**
	 * @param list<Node> $body
	 * @param list<string> $assigned
	 * @param array{string, Expr}|null $element
	 */
	public function __construct(
		array $body,
		bool $atLeastOnce,
		array $assigned = [],
		?array $element = null,
		?Expr $literal = null
	)
	{
		$this->body = $body;
		$this->atLeastOnce = $atLeastOnce;
		$this->assigned = $assigned;
		$this->element = $element;
		$this->literal = $literal;
	}

	// The array literal a foreach iterates: every variable it assigns, a destructured one included, may hold any object
	// the items hold.
	public function getLiteral(): ?Expr
	{
		return $this->literal;
	}

	// The variable a foreach assigns each element of a property to, and the property.

	/**
	 * @return array{string, Expr}|null
	 */
	public function getElement(): ?array
	{
		return $this->element;
	}

	// The variables each run of the body starts by assigning: a foreach's value and key.

	/**
	 * @return list<string>
	 */
	public function getAssigned(): array
	{
		return $this->assigned;
	}

	/**
	 * @return list<Node>
	 */
	public function getBody(): array
	{
		return $this->body;
	}

	public function runsAtLeastOnce(): bool
	{
		return $this->atLeastOnce;
	}

}
