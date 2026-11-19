#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/html.php <vendor dir> <merged.cov> <html dir>

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Html\Facade;

[, $vendorDir, $mergedFile, $htmlDir] = $argv;
require $vendorDir . '/autoload.php';
ini_set('memory_limit', '-1');

$coverage = include $mergedFile;
assert($coverage instanceof CodeCoverage);
(new Facade())->process($coverage, $htmlDir);
