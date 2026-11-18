<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

final class OutsideKeptAction
{

	private string $name;

	private string $href;

	/** @var callable|null */
	private $renderer = null;

	public function __construct(string $name, string $href)
	{
		$this->name = $name;
		$this->href = $href;
	}

	public function setCustomRender(callable $renderer): self
	{
		$this->renderer = $renderer;

		return $this;
	}

}
