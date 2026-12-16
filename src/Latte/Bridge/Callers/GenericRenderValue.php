<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Support\Tag\TagValue;
use function array_keys;
use function implode;
use function ksort;

/**
 * The parameters a method renders the template of as its callers pass it, by position.
 */
final class GenericRenderValue implements TagValue
{

	/** @var array<int, string> */
	private array $parameters;

	/**
	 * @param array<int, string> $parameters the parameter name where written, by position
	 */
	public function __construct(array $parameters)
	{
		ksort($parameters);
		$this->parameters = $parameters;
	}

	/**
	 * @return array<int, string>
	 */
	public function getParameters(): array
	{
		return $this->parameters;
	}

	public function equals(TagValue $other): bool
	{
		return $other instanceof self && array_keys($other->parameters) === array_keys($this->parameters);
	}

	public function describe(): string
	{
		$names = [];
		foreach ($this->parameters as $name) {
			$names[] = '$' . $name;
		}

		return implode(', ', $names);
	}

}
