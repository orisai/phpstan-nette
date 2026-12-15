<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\NestedTrait;

use Nette\Application\UI\Control;

final class NestedConventionControl extends Control
{

	use NestedConventionUnrelatedTrait;
	use NestedConventionOuterTrait;

	public function render(): void
	{
		$this->template->render($this->getPanelTemplateFile());
	}

}
