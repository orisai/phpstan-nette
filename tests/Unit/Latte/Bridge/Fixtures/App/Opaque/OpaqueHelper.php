<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Opaque;

use Nette\Bridges\ApplicationLatte\Template;

final class OpaqueHelper
{

	public function fill(Template $template): void
	{
		$template->filled = 1;
	}

	public static function decorate(Template $template): void
	{
		$template->decorated = 1;
		$template->addFilter('decorated', 'trim');
	}

	/**
	 * @param mixed $template
	 */
	public function replace(&$template): void
	{
		$template = null;
	}

}
