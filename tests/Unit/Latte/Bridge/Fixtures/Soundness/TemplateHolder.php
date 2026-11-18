<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Bridges\ApplicationLatte\Template;

final class TemplateHolder
{

	public Template $template;

	public function __construct(Template $template)
	{
		$this->template = $template;
	}

}
