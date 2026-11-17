<?php declare(strict_types = 1);

use PHPStan\Process\Restart\OpcacheSettings;
use Tally\Configuration;

// The cases load the library from the primary vendor directory, Tally from its own.
require_once __DIR__ . '/../../tests/bootstrap.php';

return Configuration::create()
	->withPaths([__DIR__ . '/../../tests/Benchmark'])
	// bin/phpstan restarts PHP with these OPcache settings and calls gc_disable(); the cases run without the restart.
	->withIniEntries([...OpcacheSettings::getIniEntries(), 'memory_limit=-1', 'zend.enable_gc=0'])
	->withTimeLimits(120, 40 * 60)
	->withNamedArguments(true);
