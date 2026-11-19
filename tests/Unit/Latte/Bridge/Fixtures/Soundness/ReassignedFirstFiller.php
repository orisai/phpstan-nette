<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Bridges\ApplicationLatte\Template;

final class ReassignedFirstFiller
{

	public function fill(Template $template): void
	{
		$template->first = 1;
	}

}
