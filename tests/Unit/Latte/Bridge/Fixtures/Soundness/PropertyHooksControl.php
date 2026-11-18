<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class PropertyHooksControl extends Control
{

	public int $count = 0 {
		set {
			$this->template->counted = $value;
			$this->count = $value;
		}
	}

	public Template $own {
		get => $this->template;
	}

	public function renderSet(): void
	{
		$this->count = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderGet(): void
	{
		$this->own->fromHook = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderRead(): void
	{
		$count = $this->count;
		$this->template->render(__DIR__ . '/t.latte');
	}

}
