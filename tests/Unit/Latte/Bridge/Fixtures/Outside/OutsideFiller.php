<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

final class OutsideFiller
{

	public function __construct(?Template $template = null)
	{
		if ($template !== null) {
			$template->constructed = 1;
		}
	}

	public function fill(Template $template): void
	{
		$template->vendorFilled = 1;
		$this->more($template);
	}

	private function more(Template $template): void
	{
		$template->addFilter('vendorFilter', 'trim');
	}

	public static function touch(Control $control): void
	{
		$control->template->touched = 1;
	}

}
