<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Countable;
use Nette\Bridges\ApplicationLatte\Template;

final class FactoryVarsIntersectionUserTemplateReplica extends Template
{

	public FactoryVarsUserReplica&Countable $user;

}
