<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

/**
 * The action, render or signal method a link targets.
 */
final class LinkMethod
{

	private string $class;

	private string $name;

	/** @var list<LinkParameter> */
	private array $parameters;

	/**
	 * @param list<LinkParameter> $parameters
	 */
	public function __construct(string $class, string $name, array $parameters)
	{
		$this->class = $class;
		$this->name = $name;
		$this->parameters = $parameters;
	}

	public function describe(): string
	{
		return $this->class . '::' . $this->name . '()';
	}

	/**
	 * @return list<LinkParameter>
	 */
	public function getParameters(): array
	{
		return $this->parameters;
	}

}
