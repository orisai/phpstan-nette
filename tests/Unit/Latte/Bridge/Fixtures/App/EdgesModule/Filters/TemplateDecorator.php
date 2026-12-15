<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule\Filters;

use Nette\Application\UI\Template;

interface TemplateDecorator
{

	public function decorate(Template $template): void;

}
