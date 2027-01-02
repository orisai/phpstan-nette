<?php declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Fixtures\LoadWarning;

use Nette\Bridges\ApplicationLatte\Template;
use function trigger_error;
use const E_USER_WARNING;

trigger_error('a warning of loading', E_USER_WARNING);

class WarningTemplate extends Template
{

	public string $title = '';

}
