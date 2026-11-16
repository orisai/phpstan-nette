<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Bridges\ApplicationLatte\Template;

final class OutsideTemplate extends Template
{

	public string $headline = '';

}
