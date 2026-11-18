<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

final class OutsideKeptAction
{

	/** @var OutsideKeptGrid */
	private $grid;

	/** @var string */
	private $name;

	/** @var mixed */
	private $customRender;

	/**
	 * @param array<string, mixed> $arguments
	 */
	public function __construct(OutsideKeptGrid $grid, string $name, string $label, ?string $destination, array $arguments)
	{
		$this->grid = $grid;
		$this->name = $name;
	}

	/**
	 * @param callable $callback
	 * @return self
	 */
	public function setCustomRender($callback)
	{
		$this->customRender = $callback;

		return $this;
	}

}
