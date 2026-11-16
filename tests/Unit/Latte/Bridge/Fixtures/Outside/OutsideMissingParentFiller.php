<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Bridges\ApplicationLatte\Template;

// @phpstan-ignore class.notFound
final class OutsideMissingParentFiller extends OutsideNotInstalledBase
{

	public function fill(Template $template): void
	{
		$template->fromMissingParent = 1;
	}

}
