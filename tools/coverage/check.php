#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/check.php shrink [--base=<gaps.json of the base revision>]
//   or: tools/coverage/check.php <check|report|baseline> <vendor dir> [--base=<gaps.json of the base revision>]
//   [--summary=<file>] [--report=<file>] [--clover=<file>] [--html=<dir>] [--dependents=<executed.json>,...]
//   <executed.json of each profile>...
// check: fails on an uncovered gap of src/ the backlog does not hold, on an entry that matches none, and on code marked
//   untestable without a reason; --summary appends the result as Markdown.
// report: prints the coverage per namespace and writes every gap with its classification to --report.
// baseline: rewrites the data file to the gaps of the run, keeping the classifications, new gaps unclassified.
// shrink: fails when the data file adds an entry to the base revision's or weakens the class of one, without coverage.

use OrisaiCoverage\Gaps;

$root = dirname(__DIR__, 2);
$dataFile = 'tools/coverage/gaps.json';
$arguments = array_slice($argv, 1);
$command = array_shift($arguments);
$readBacklog = static function (string $path, string $name): array {
	try {
		return Gaps::backlog((string) @file_get_contents($path), $name);
	} catch (RuntimeException $e) {
		fwrite(STDERR, $e->getMessage() . "\n");
		exit(2);
	}
};

if ($command === 'shrink') {
	require __DIR__ . '/Gaps.php';
	$base = preg_match('~^--base=(.+)$~', (string) ($arguments[0] ?? ''), $match) === 1 ? $match[1] : null;
	$entries = $readBacklog($root . '/' . $dataFile, $dataFile);
	if ($base === null || !is_file($base)) {
		printf("%s: %d entries, no base revision to hold the backlog to.\n", $dataFile, count($entries));
		exit(0);
	}

	$failures = Gaps::shrinks($entries, $readBacklog($base, 'the base revision\'s ' . $dataFile), $dataFile);
	foreach ($failures as $failure) {
		fwrite(STDERR, $failure . "\n");
	}

	printf("%s: %d entries, %d growing the backlog.\n", $dataFile, count($entries), count($failures));
	exit($failures === [] ? 0 : 1);
}

$vendorDir = array_shift($arguments);
if (!in_array($command, ['check', 'report', 'baseline'], true) || $vendorDir === null) {
	fwrite(STDERR, "Usage: tools/coverage/check.php shrink [--base=<file>] | <check|report|baseline> <vendor dir> [options] <executed.json>...\n");
	exit(2);
}

require $root . '/' . $vendorDir . '/autoload.php';
require __DIR__ . '/Gaps.php';
ini_set('memory_limit', '-1');

$options = ['base' => null, 'summary' => null, 'report' => null, 'dependents' => null, 'clover' => null, 'html' => null];
$runFiles = [];
foreach ($arguments as $argument) {
	if (preg_match('~^--(base|summary|report|dependents|clover|html)=(.*)$~', $argument, $match) === 1) {
		$options[$match[1]] = $match[2] === '' ? null : $match[2];
	} else {
		$runFiles[] = $argument;
	}
}

$readJson = static function (string $file): array {
	$decoded = json_decode((string) @file_get_contents($file), true);
	if (!is_array($decoded)) {
		fwrite(STDERR, sprintf("%s is no JSON object.\n", $file));
		exit(2);
	}

	return $decoded;
};

$config = $readJson(__DIR__ . '/config.json');
$profiles = $config['profiles'];

$runs = array_map($readJson, $runFiles);
$ran = array_values(array_unique(array_map(static fn (array $run): string => (string) $run['profile'], $runs)));
$missing = array_values(array_diff($profiles, $ran));
if ($missing !== []) {
	fwrite(STDERR, sprintf(
		"The coverage of every profile (%s) is needed; not given: %s. make coverage-check records them all.\n",
		implode(', ', $profiles),
		implode(', ', $missing),
	));
	exit(2);
}

$sourceFiles = Gaps::sourceFiles($root, (string) $config['source']);
$merged = Gaps::forFiles($root, $sourceFiles, Gaps::unite($runs));

$entries = is_file($root . '/' . $dataFile) ? $readBacklog($root . '/' . $dataFile, $dataFile) : [];

$executable = 0;
$covered = 0;
$byNamespace = [];
$unexplained = [];
foreach ($merged['files'] as $file => $counts) {
	$executable += $counts['executable'];
	$covered += $counts['covered'];
	$namespace = implode('/', array_slice(explode('/', dirname($file)), 0, 2));
	$byNamespace[$namespace]['executable'] = ($byNamespace[$namespace]['executable'] ?? 0) + $counts['executable'];
	$byNamespace[$namespace]['covered'] = ($byNamespace[$namespace]['covered'] ?? 0) + $counts['covered'];
	if ($counts['unexplained'] !== []) {
		$unexplained[$file] = $counts['unexplained'];
	}
}

$percent = static fn (int $part, int $whole): string => sprintf('%.2f %%', 100 * $part / max(1, $whole));
$totals = sprintf(
	'%d of %d executable lines of %s covered (%s), %d uncovered gaps; profiles %s',
	$covered,
	$executable,
	$config['source'],
	$percent($covered, $executable),
	count($merged['gaps']),
	implode(', ', $ran),
);
echo $totals, "\n";

if ($command === 'report') {
	ksort($byNamespace);
	foreach ($byNamespace as $namespace => $counts) {
		printf("  %-40s %6d / %6d  %s\n", $namespace, $counts['covered'], $counts['executable'], $percent($counts['covered'], $counts['executable']));
	}

	$report = [];
	foreach ($merged['gaps'] as $key => $gap) {
		$entry = $entries[$key] ?? null;
		$report[] = $gap + ['class' => $entry['class'] ?? null, 'reason' => $entry['reason'] ?? null];
	}

	if ($options['dependents'] !== null) {
		$dependents = Gaps::unite(array_map($readJson, explode(',', $options['dependents'])), (string) $config['package'] . ':');
		$byDependents = 0;
		foreach ($report as $index => $gap) {
			$hit = 0;
			for ($line = $gap['start']; $line <= $gap['end']; $line++) {
				if (isset($dependents[$gap['file']][$line])) {
					$hit++;
				}
			}

			$report[$index]['dependentsExecute'] = $hit;
			if ($hit > 0) {
				$byDependents++;
			}
		}

		printf("%d of the %d gaps have lines the dependents' suites execute.\n", $byDependents, count($report));
	}

	if ($options['clover'] !== null || $options['html'] !== null) {
		Gaps::writeReports($root, $merged['files'], $options['clover'], $options['html']);
		foreach (['clover' => 'Clover', 'html' => 'HTML'] as $option => $name) {
			if ($options[$option] !== null) {
				printf("%s written to %s.\n", $name, $options[$option]);
			}
		}
	}

	if ($options['report'] !== null) {
		file_put_contents($options['report'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		printf("Gaps written to %s.\n", $options['report']);
	}

	exit(0);
}

if ($command === 'baseline') {
	$written = [];
	foreach ($merged['gaps'] as $key => $gap) {
		$entry = $entries[$key] ?? ['key' => $key, 'class' => 'unclassified'];
		$entry['at'] = sprintf('%s:%d-%d', $gap['file'], $gap['start'], $gap['end']);
		$written[$key] = $entry;
	}

	ksort($written);
	file_put_contents(
		$root . '/' . $dataFile,
		json_encode(['gaps' => array_values($written)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
	);
	printf("%s: %d entries.\n", $dataFile, count($written));
	exit(0);
}

$baseEntries = null;
if ($options['base'] !== null && is_file($options['base'])) {
	$baseEntries = $readBacklog($options['base'], "the base revision's " . $dataFile);
}

$result = Gaps::check($merged['gaps'], $entries, $baseEntries, $unexplained, $dataFile);
$backlog = [];
foreach ($result['counts'] as $class => $count) {
	$backlog[] = sprintf('%d %s (%d lines)', $count, $class, $result['lines'][$class]);
}

printf(
	"Backlog: %s%s\n",
	$backlog === [] ? 'none' : implode(', ', $backlog),
	$baseEntries === null ? ' (no base revision to hold the backlog to)' : '',
);

if ($options['summary'] !== null) {
	$markdown = "## Coverage\n\n" . $totals . "\n\nBacklog of " . $dataFile . ': '
		. ($backlog === [] ? 'none' : implode(', ', $backlog)) . "\n\n";
	if ($result['failures'] === []) {
		$markdown .= "No uncovered code outside the backlog.\n";
	} else {
		$byPlace = [];
		foreach ($result['failures'] as $failure) {
			$byPlace[$failure['file'] ?? $dataFile][$failure['scope'] ?? '(file)'][] = $failure['message'];
		}

		ksort($byPlace);
		$markdown .= sprintf("### %d problem(s)\n\n", count($result['failures']));
		foreach ($byPlace as $file => $scopes) {
			$markdown .= sprintf("- `%s`\n", $file);
			ksort($scopes);
			foreach ($scopes as $scope => $messages) {
				$markdown .= sprintf("  - `%s`\n", $scope);
				foreach ($messages as $message) {
					$markdown .= sprintf("    - %s\n", strtr($message, ["\n" => ' ']));
				}
			}
		}
	}

	file_put_contents($options['summary'], $markdown . "\n", FILE_APPEND);
}

if ($result['failures'] === []) {
	echo "OK\n";
	exit(0);
}

fwrite(STDERR, sprintf(
	"\n%d problem(s):\n\n%s\n",
	count($result['failures']),
	implode("\n\n", array_column($result['failures'], 'message')),
));
exit(1);
