<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

/**
 * A parameter of an action, render or signal method, as nette/application converts a link argument for it.
 */
final class LinkParameter
{

	private string $name;

	private ?string $type;

	private bool $required;

	/**
	 * @param string|null $type the type Nette converts to, null where it cannot be read
	 * @param bool $required whether a link without a value for it fails
	 */
	public function __construct(string $name, ?string $type, bool $required)
	{
		$this->name = $name;
		$this->type = $type;
		$this->required = $required;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getType(): ?string
	{
		return $this->type;
	}

	public function isRequired(): bool
	{
		return $this->required;
	}

}
