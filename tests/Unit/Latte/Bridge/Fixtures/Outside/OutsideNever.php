<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Bridges\ApplicationLatte\Template;

final class OutsideNever
{

	/**
	 * @return never
	 */
	public static function finish(Template $template): void
	{
		$template->finished = 1;
		echo $template->renderToString();
		exit;
	}

	public static function stop(Template $template): void
	{
		$template->stopped = 1;
		echo $template->renderToString();
	}

}
