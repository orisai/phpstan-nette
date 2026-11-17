#!/usr/bin/env php
<?php declare(strict_types = 1);

// Compares two `tally run --output` directories case by case: tools/tally/compare.php <base> <head>

use Nette\Utils\Finder;

require __DIR__ . '/../../vendor/autoload.php';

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

if (count($argv) !== 3) {
	fwrite(STDERR, "Usage: compare.php <base results> <head results>\n");
	exit(2);
}

/** @var array<string, array<string, int>> $base */
$base = $read($argv[1]);
/** @var array<string, array<string, int>> $head */
$head = $read($argv[2]);

printf("%-80s %-12s %16s %16s %9s\n", 'Benchmark', 'Metric', 'Base', 'Head', 'Change');
foreach (array_unique([...array_keys($base), ...array_keys($head)]) as $id) {
	$label = preg_replace('~^Tests\\\\OriPhpstan\\\\Nette\\\\Benchmark\\\\~', '', $id);
	foreach (['instructions', 'cycles', 'memory'] as $metric) {
		$before = $base[$id][$metric] ?? null;
		$after = $head[$id][$metric] ?? null;
		$change = $before !== null && $after !== null && $before !== 0
			? sprintf('%+.2f %%', ($after - $before) / $before * 100)
			: '';
		printf(
			"%-80s %-12s %16s %16s %9s\n",
			$label,
			$metric,
			$before === null ? '-' : number_format($before),
			$after === null ? '-' : number_format($after),
			$change,
		);
		$label = '';
	}
}
