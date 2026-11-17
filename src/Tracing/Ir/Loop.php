<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

final class Loop implements Node
{

	/** @var list<Node> */
	private array $body;

	private bool $atLeastOnce;

	/** @var list<string> */
	private array $assigned;

	/**
	 * @param list<Node> $body
	 * @param list<string> $assigned
	 */
	public function __construct(array $body, bool $atLeastOnce, array $assigned = [])
	{
		$this->body = $body;
		$this->atLeastOnce = $atLeastOnce;
		$this->assigned = $assigned;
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
