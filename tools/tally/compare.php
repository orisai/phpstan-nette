#!/usr/bin/env php
<?php declare(strict_types = 1);

// Compares two `tally run --output` directories case by case: tools/tally/compare.php [--markdown] <base> <head>
// With --markdown it prints a table for a job summary and warns of every case past WARN_ABOVE.

use Nette\Utils\Finder;

require __DIR__ . '/../../vendor/autoload.php';

/** Percent of instructions, either way */
const WARN_ABOVE = 0.3;

$read = static function (string $directory): array {
	$results = [];
	foreach (Finder::findFiles('*.json')->from($directory) as $file) {
		/** @var array{id: string, metrics: array<string, int>} $result */
		$result = json_decode((string) file_get_contents((string) $file), true, 512, JSON_THROW_ON_ERROR);
		$results[$result['id']] = $result['metrics'];
	}

	ksort($results);

	return $results;
};

$arguments = array_slice($argv, 1);
$markdown = ($arguments[0] ?? null) === '--markdown';
if ($markdown) {
	array_shift($arguments);
}

if (count($arguments) !== 2) {
	fwrite(STDERR, "Usage: compare.php [--markdown] <base results> <head results>\n");
	exit(2);
}

/** @var array<string, array<string, int>> $base */
$base = $read($arguments[0]);
/** @var array<string, array<string, int>> $head */
$head = $read($arguments[1]);

$metrics = ['instructions', 'cycles', 'memory'];
$rows = [];
$past = [];
foreach (array_unique([...array_keys($base), ...array_keys($head)]) as $id) {
	$label = (string) preg_replace('~^Tests\\\\OriPhpstan\\\\Nette\\\\Benchmark\\\\~', '', $id);
	foreach ($metrics as $metric) {
		$before = $base[$id][$metric] ?? null;
		$after = $head[$id][$metric] ?? null;
		$change = $before !== null && $after !== null && $before !== 0
			? ($after - $before) / $before * 100
			: null;
		$rows[$label][$metric] = [
			$before === null ? '-' : number_format($before),
			$after === null ? '-' : number_format($after),
			$change === null ? '' : sprintf('%+.2f %%', $change),
		];
		if ($metric === 'instructions' && $change !== null && abs($change) > WARN_ABOVE) {
			$past[$label] = sprintf('%s %+.2f %%', $label, $change);
		}
	}
}

if (!$markdown) {
	printf("%-80s %-12s %16s %16s %9s\n", 'Benchmark', 'Metric', 'Base', 'Head', 'Change');
	foreach ($rows as $label => $row) {
		foreach ($metrics as $metric) {
			printf("%-80s %-12s %16s %16s %9s\n", $label, $metric, ...$row[$metric]);
			$label = '';
		}
	}

	exit(0);
}

echo $past === []
	? sprintf("No case differs by more than ±%s %% of its instructions.\n", WARN_ABOVE)
	: sprintf(
		"> [!WARNING]\n> %d of %d cases differ by more than ±%s %% of their instructions: %s.\n",
		count($past),
		count($rows),
		WARN_ABOVE,
		implode(', ', $past),
	);

echo "\n| Case | Instructions before | Instructions | Change | Cycles | Memory |\n|---|---:|---:|---:|---:|---:|\n";
foreach ($rows as $label => $row) {
	[$before, $after, $change] = $row['instructions'];
	printf(
		"| `%s` | %s | %s | %s | %s | %s |\n",
		$label,
		$before,
		$after,
		isset($past[$label]) ? '**' . $change . '**' : $change,
		$row['cycles'][2],
		$row['memory'][2],
	);
}
