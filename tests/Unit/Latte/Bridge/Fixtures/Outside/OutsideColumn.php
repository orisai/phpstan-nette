<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function assert;

final class OutsideColumn
{

	public ?self $next = null;

	private Control $grid;

	private string $name;

	public function __construct(Control $grid, string $name)
	{
		$this->grid = $grid;
		$this->name = $name;
	}

	public function link(self $other): void
	{
		$this->next = $other;
		$other->next = $this;
	}

	public function render(): void
	{
		$template = $this->grid->getTemplate();
		assert($template instanceof Template);
		$template->column = $this->name;
		if ($this->next !== null) {
			$this->next->render();
		}
	}

}
