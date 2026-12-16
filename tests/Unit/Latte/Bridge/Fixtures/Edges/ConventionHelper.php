<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges;

use Nette\Bridges\ApplicationLatte\Template;

/** Names a presenter's file by a method of its own. */
final class ConventionHelper
{

	public function apply(Template $template): void
	{
		$template->setFile($this->templatePath());
	}

	private function templatePath(): string
	{
		return __DIR__ . '/../App/discoveryStaticReturn.latte';
	}

}
