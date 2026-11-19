#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/merge.php <vendor dir> <phpunit.cov> <parts dir> <clover.xml> <merged.cov>

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\PHP;

[, $vendorDir, $phpunitFile, $partsDir, $cloverFile, $mergedFile] = $argv;
require $vendorDir . '/autoload.php';
ini_set('memory_limit', '-1');

$summary = static function (string $label, CodeCoverage $coverage): void {
	$report = $coverage->getReport();
	printf(
		"%-40s lines %d / %d = %.2f %%\n",
		$label,
		$report->numberOfExecutedLines(),
		$report->numberOfExecutableLines(),
		100 * $report->numberOfExecutedLines() / max(1, $report->numberOfExecutableLines()),
	);
};

$coverage = include $phpunitFile;
assert($coverage instanceof CodeCoverage);
$summary('PHPUnit processes', $coverage);

$parts = glob($partsDir . '/*.raw');
$failures = [];
foreach ($parts as $file) {
	$content = file_get_contents($file);
	$part = $content === false ? false : unserialize($content);
	if (!is_array($part) || !is_array($part['data'] ?? null)) {
		$failures[] = sprintf(
			'%s (%s)',
			$file,
			is_array($part) ? 'no coverage data from: ' . implode(' ', $part['argv']) : 'unreadable',
		);
		continue;
	}

	$coverage->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($part['data']), $part['test'] ?? 'spawned');
}

if ($failures !== []) {
	fwrite(STDERR, sprintf(
		"%d of %d parts of spawned PHPStan processes are unreadable or hold no coverage (is pcov on in them?):\n%s\n",
		count($failures),
		count($parts),
		implode("\n", $failures),
	));
	exit(1);
}

$summary(sprintf('With %d spawned PHPStan processes', count($parts)), $coverage);
(new Clover())->process($coverage, $cloverFile);

// The HTML report of the per-test lists of every line takes over a gigabyte.
$data = $coverage->getData(true);
$lines = $data->lineCoverage();
foreach ($lines as $path => $fileLines) {
	foreach ($fileLines as $line => $tests) {
		if ($tests !== null && $tests !== []) {
			$lines[$path][$line] = ['tests'];
		}
	}
}

$data->setLineCoverage($lines);
$coverage->setTests(['tests' => ['size' => 'unknown', 'status' => -1, 'fromTestcase' => false]]);
(new PHP())->process($coverage, $mergedFile);
