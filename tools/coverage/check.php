#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/check.php <check|report|baseline> <vendor dir> [--base=<gaps.json of the base revision>]
//   [--report=<file>] [--clover=<file>] [--html=<dir>] [--dependents=<executed.json>,...] <executed.json>...
// check: fails on an uncovered gap of src/ the data file does not justify, and on an entry that no longer matches one.
// report: prints the coverage per namespace and writes every gap with its classification to --report.
// baseline: rewrites the data file to the gaps of the run, keeping the classifications, new gaps unclassified.

use OrisaiCoverage\Gaps;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlFacade;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser;

$root = dirname(__DIR__, 2);
$arguments = array_slice($argv, 1);
$command = array_shift($arguments);
$vendorDir = array_shift($arguments);
if (!in_array($command, ['check', 'report', 'baseline'], true) || $vendorDir === null) {
	fwrite(STDERR, "Usage: tools/coverage/check.php <check|report|baseline> <vendor dir> [options] <executed.json>...\n");
	exit(2);
}

require $root . '/' . $vendorDir . '/autoload.php';
require __DIR__ . '/Gaps.php';
ini_set('memory_limit', '-1');

$options = ['base' => null, 'report' => null, 'dependents' => null, 'clover' => null, 'html' => null];
$runFiles = [];
foreach ($arguments as $argument) {
	if (preg_match('~^--(base|report|dependents|clover|html)=(.*)$~', $argument, $match) === 1) {
		$options[$match[1]] = $match[2];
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
$dataFile = 'tools/coverage/gaps.json';
$primaryProfile = (string) $config['primary'];
$profiles = $config['profiles'];

$runs = array_map($readJson, $runFiles);
$ran = array_values(array_unique(array_map(static fn (array $run): string => (string) $run['profile'], $runs)));
$missing = array_values(array_diff($profiles, $ran));
if ($runs === []) {
	fwrite(STDERR, "No executed.json given; make coverage writes one.\n");
	exit(2);
}

$mode = $missing === [] ? 'full' : ($ran === [$primaryProfile] ? 'primary' : 'partial');
$sourceFiles = Gaps::sourceFiles($root, (string) $config['source']);
$merged = Gaps::forFiles($root, $sourceFiles, Gaps::unite($runs));
$context = ['mode' => $mode];
if ($mode !== 'partial') {
	$primaryRuns = array_values(array_filter($runs, static fn (array $run): bool => $run['profile'] === $primaryProfile));
	$primary = $mode === 'primary' ? $merged : Gaps::forFiles($root, $sourceFiles, Gaps::unite($primaryRuns));
	$coveredElsewhere = [];
	if ($mode === 'full') {
		$byProfile = [];
		foreach ($runs as $run) {
			if ($run['profile'] !== $primaryProfile) {
				$byProfile[$run['profile']] = Gaps::unite([$run]);
			}
		}

		foreach ($primary['gaps'] as $key => $gap) {
			foreach ($byProfile as $profile => $executed) {
				for ($line = $gap['start']; $line <= $gap['end']; $line++) {
					if (isset($executed[$gap['file']][$line])) {
						$coveredElsewhere[$key][] = $profile;
						break;
					}
				}
			}
		}
	}

	$context += ['primaryGaps' => $primary['gaps'], 'primaryFiles' => $primary['files'], 'coveredElsewhere' => $coveredElsewhere];
}

$data = is_file($root . '/' . $dataFile) ? $readJson($root . '/' . $dataFile) : ['gaps' => []];
$entries = [];
foreach ($data['gaps'] as $entry) {
	$entries[(string) $entry['key']] = $entry;
}

$executable = 0;
$covered = 0;
$byNamespace = [];
foreach ($merged['files'] as $file => $counts) {
	$executable += $counts['executable'];
	$covered += $counts['covered'];
	$namespace = implode('/', array_slice(explode('/', dirname($file)), 0, 2));
	$byNamespace[$namespace]['executable'] = ($byNamespace[$namespace]['executable'] ?? 0) + $counts['executable'];
	$byNamespace[$namespace]['covered'] = ($byNamespace[$namespace]['covered'] ?? 0) + $counts['covered'];
}

$percent = static fn (int $part, int $whole): string => sprintf('%.2f %%', 100 * $part / max(1, $whole));
printf(
	"%s: %d of %d executable lines of %s covered (%s), %d uncovered gaps; profiles %s%s\n",
	$mode === 'full' ? 'Merged' : ucfirst($mode),
	$covered,
	$executable,
	$config['source'],
	$percent($covered, $executable),
	count($merged['gaps']),
	implode(', ', $ran),
	$missing === [] ? '' : ' (not collected: ' . implode(', ', $missing) . ')',
);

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
		$filter = new Filter();
		$raw = [];
		foreach ($merged['files'] as $file => $counts) {
			$filter->includeFile($root . '/' . $file);
			$uncovered = array_flip($counts['uncovered']);
			$analyser = new ParsingFileAnalyser(true, false);
			foreach (array_keys($analyser->executableLinesIn($root . '/' . $file)) as $line) {
				$raw[$root . '/' . $file][$line] = isset($uncovered[$line]) ? -1 : 1;
			}
		}

		$driver = new class extends Driver {

			public function nameAndVersion(): string
			{
				return 'tools/coverage';
			}

			public function start(): void
			{
			}

			public function stop(): RawCodeCoverageData
			{
				return RawCodeCoverageData::fromXdebugWithoutPathCoverage([]);
			}

		};
		$coverage = new CodeCoverage($driver, $filter);
		$coverage->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($raw), 'tests');
		if ($options['clover'] !== null) {
			(new Clover())->process($coverage, $options['clover']);
			printf("Clover written to %s.\n", $options['clover']);
		}

		if ($options['html'] !== null) {
			(new HtmlFacade())->process($coverage, $options['html']);
			printf("HTML written to %s.\n", $options['html']);
		}
	}

	if ($options['report'] !== null) {
		file_put_contents($options['report'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		printf("Gaps written to %s.\n", $options['report']);
	}

	exit(0);
}

if ($command === 'baseline') {
	if ($mode === 'partial') {
		fwrite(STDERR, "The baseline needs the primary profile or every profile.\n");
		exit(2);
	}

	$written = [];
	foreach ($merged['gaps'] as $key => $gap) {
		$entry = $entries[$key] ?? ['key' => $key, 'class' => 'unclassified'];
		$entry['at'] = sprintf('%s:%d-%d', $gap['file'], $gap['start'], $gap['end']);
		$written[$key] = $entry;
	}

	foreach ($entries as $key => $entry) {
		if (!isset($written[$key]) && trim((string) ($entry['nondeterministic'] ?? '')) !== '') {
			$written[$key] = $entry;
		}

		if (($entry['class'] ?? '') === Gaps::CoveredOn && !isset($written[$key])) {
			$written[$key] = $entry;
		}
	}

	if ($mode === 'full') {
		foreach ($written as $key => $entry) {
			if (($entry['class'] ?? '') === Gaps::CoveredOn) {
				unset($written[$key]);
			}
		}

		$taken = array_fill_keys(array_keys($written), true);
		foreach (Gaps::coveredOnNeeds($merged['gaps'], $context['primaryGaps'], $context['coveredElsewhere']) as $identical => $needed) {
			foreach ($needed as [$gap, $profilesCovering]) {
				if (isset($written[$gap['key']]) && !isset($merged['gaps'][$gap['key']])) {
					continue;
				}

				$whole = $context['primaryFiles'][$gap['file']]['covered'] === 0;
				$entryKey = $whole ? 'file:' . $gap['file'] : Gaps::freeKey($identical, $taken);
				$taken[$entryKey] = true;
				$previous = $written[$entryKey]['profiles'] ?? [];
				$profilesCovering = array_values(array_unique(array_merge($previous, $profilesCovering)));
				sort($profilesCovering);
				$written[$entryKey] = [
					'key' => $entryKey,
					'class' => Gaps::CoveredOn,
					'profiles' => $profilesCovering,
					'at' => $whole ? $gap['file'] : sprintf('%s:%d-%d', $gap['file'], $gap['start'], $gap['end']),
				];
			}
		}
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
if ($options['base'] !== null && $options['base'] !== '' && is_file($options['base'])) {
	$baseEntries = [];
	foreach ($readJson($options['base'])['gaps'] ?? [] as $entry) {
		$baseEntries[(string) $entry['key']] = $entry;
	}
}

if ($mode === 'partial') {
	fwrite(STDERR, sprintf(
		"The check needs the primary profile (%s) alone or every profile (%s); this run has %s.\n",
		$primaryProfile,
		implode(', ', $profiles),
		implode(', ', $ran),
	));
	exit(2);
}

$result = Gaps::check($merged['gaps'], $entries, $baseEntries, $context, $dataFile);
$summary = [];
foreach ($result['counts'] as $class => $count) {
	$summary[] = sprintf('%d %s', $count, $class);
}

printf("Gaps by class: %s%s\n", $summary === [] ? 'none' : implode(', ', $summary), $baseEntries === null ? ' (no base revision to hold the baseline to)' : '');
if ($mode === 'primary') {
	printf("Only the primary profile ran: CI checks the merge of every profile (%s).\n", implode(', ', $profiles));
}

if ($result['failures'] === []) {
	echo "OK\n";
	exit(0);
}

fwrite(STDERR, sprintf("\n%d problem(s):\n\n%s\n", count($result['failures']), implode("\n\n", $result['failures'])));
exit(1);
