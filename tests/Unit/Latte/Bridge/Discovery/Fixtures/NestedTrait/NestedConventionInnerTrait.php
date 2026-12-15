<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\NestedTrait;

trait NestedConventionInnerTrait
{

	public function getPanelTemplateFile(): string
	{
		return __DIR__ . '/panel.latte';
	}

}
