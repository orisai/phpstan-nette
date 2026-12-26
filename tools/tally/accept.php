<?php declare(strict_types = 1);

// The configuration of make bench-accept: without a tolerance every case is accepted, one drifted within the tolerance too.

use Tally\Attribute\RelativeTolerance;
use Tally\Configuration;

$configuration = require __DIR__ . '/tally.php';
assert($configuration instanceof Configuration);

return $configuration->withTolerance(new RelativeTolerance(0.0));
