<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

/**
 * @internal
 */
final class TryNode implements Node
{

	/** @var list<Node> */
	private array $body;

	/** @var list<list<Node>> */
	private array $catches;

	/** @var list<Node>|null */
	private ?array $finally;

	/** @var list<list<string>> */
	private array $types;

	/**
	 * @param list<Node> $body
	 * @param list<list<Node>> $catches
	 * @param list<Node>|null $finally
	 * @param list<list<string>> $types
	 */
	public function __construct(array $body, array $catches, ?array $finally, array $types = [])
	{
		$this->body = $body;
		$this->catches = $catches;
		$this->finally = $finally;
		$this->types = $types;
	}

	// The classes each catch names.

	/**
	 * @return list<list<string>>
	 */
	public function getTypes(): array
	{
		return $this->types;
	}

	/**
	 * @return list<Node>
	 */
	public function getBody(): array
	{
		return $this->body;
	}

	/**
	 * @return list<list<Node>>
	 */
	public function getCatches(): array
	{
		return $this->catches;
	}

	/**
	 * @return list<Node>|null
	 */
	public function getFinally(): ?array
	{
		return $this->finally;
	}

}
