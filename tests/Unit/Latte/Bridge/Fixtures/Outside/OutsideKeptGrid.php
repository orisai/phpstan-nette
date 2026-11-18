<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

class OutsideKeptGrid
{

	/** @var list<object> */
	private array $components = [];

	/** @var object|null */
	private $parent;

	/**
	 * @param object|null $parent
	 */
	public function __construct($parent = null)
	{
		$this->parent = $parent;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return OutsideKeptAction
	 */
	public function addActionHref(string $name, string $label, ?string $destination = null, array $arguments = [])
	{
		return $this->components[] = new OutsideKeptAction($this, $name, $label, $destination, $arguments);
	}

	/**
	 * @return OutsideKeptColumn
	 */
	public function addColumnText(string $name, string $label)
	{
		return $this->components[] = new OutsideKeptColumn($this, $name, $label);
	}

}
