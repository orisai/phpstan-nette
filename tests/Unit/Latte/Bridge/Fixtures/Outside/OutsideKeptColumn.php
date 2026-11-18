<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

final class OutsideKeptColumn
{

	/** @var OutsideKeptGrid */
	private $grid;

	/** @var mixed */
	private $customRender;

	/** @var mixed */
	private $customRenderVariables;

	public function __construct(OutsideKeptGrid $grid, string $name, string $label)
	{
		$this->grid = $grid;
	}

	/**
	 * @param mixed $callback callback or string for name of template filename
	 * @param mixed $variables
	 * @return self
	 */
	public function setCustomRender($callback, $variables = [])
	{
		$this->customRender = $callback;
		$this->customRenderVariables = $variables;

		return $this;
	}

}
