<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Latte\Engine;
use Nette\Bridges\ApplicationLatte\Template;

final class TemplateClassChannelTargetThree extends Template
{

	public static function create(): self
	{
		return new self(new Engine());
	}

}
