<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

final class Loop implements Node
{

	/** @var list<Node> */
	private array $body;

	private bool $atLeastOnce;

	/**
	 * @param list<Node> $body
	 */
	public function __construct(array $body, bool $atLeastOnce)
	{
		$this->body = $body;
		$this->atLeastOnce = $atLeastOnce;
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
