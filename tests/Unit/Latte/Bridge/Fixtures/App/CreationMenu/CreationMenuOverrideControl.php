<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CreationMenu;

use Nette\Bridges\ApplicationLatte\Template;

/** The file the parent's createTemplate() sets is overwritten on every path: it is no file this control renders. */
final class CreationMenuOverrideControl extends CreationMenuBaseControl
{

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		$template->setFile(__DIR__ . '/menuOverride.latte');

		return $template;
	}

}
