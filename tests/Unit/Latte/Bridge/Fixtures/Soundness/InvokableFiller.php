<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Bridges\ApplicationLatte\Template;

final class InvokableFiller
{

	public function __invoke(Template $template): void
	{
		$template->invoked = 1;
	}

}
