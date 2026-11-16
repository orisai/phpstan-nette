<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

abstract class OutsideBuildingBaseControl extends Control
{

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate(OutsideTemplate::class);
		$template->getLatte()->addFilter('fromVendorCreate', 'trim');

		return $template;
	}

}
