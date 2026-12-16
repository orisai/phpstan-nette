<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Bridges\ApplicationLatte\Template;

final class TypedSecondRenderer
{

	public function go(Template $template): void
	{
		$template->render(__DIR__ . '/typed-second.latte');
	}

}
