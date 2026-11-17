<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Bridges\ApplicationLatte\Template;

trait PrecisionAliasedFill
{

	public function fill(): void
	{
		$this->template->plain = 1;
	}

	public static function stamp(Template $template): void
	{
		$template->stamped = 1;
	}

}
