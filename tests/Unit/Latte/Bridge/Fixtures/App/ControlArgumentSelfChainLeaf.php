<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Template;

/**
 * Two createTemplate() overrides deep before the vendor body is reached.
 */
final class ControlArgumentSelfChainLeaf extends ControlArgumentSelfChainBase
{

	protected function createTemplate(?string $class = null): Template
	{
		return parent::createTemplate();
	}

}
