<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\UI\Control;

final class LifecycleOtherRenderFirstControl extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/lifecycle.latte');
		$other = $this->createTemplate();
		$other->setFile(__DIR__ . '/other.latte');
		$other->render();
		$this->template->render();
	}

}
