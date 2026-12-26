#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: php tools/tally/tests.php <tally>
// Runs compare.php over results of its own, and the given Tally with accept.php over a benchmark of its own.

$tally = realpath($argv[1] ?? '');
if ($tally === false) {
	fwrite(STDERR, "Usage: tests.php <tally>\n");
	exit(2);
}

$work = sys_get_temp_dir() . '/orisai-tally-tests-' . bin2hex(random_bytes(4));
mkdir($work);
register_shutdown_function(static function () use ($work): void {
	exec('rm -rf ' . escapeshellarg($work));
});

$failed = 0;
$check = static function (string $name, bool $passed, string $output) use (&$failed): void {
	echo $passed ? 'ok' : 'FAILED', " - $name\n";
	if (!$passed) {
		echo $output, "\n";
		$failed++;
	}
};

/** @param list<string> $command */
$run = static function (array $command): array {
	exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, ...$command])) . ' 2>&1', $lines, $code);

	return [$code, implode("\n", $lines)];
};

/** @param array<string, int> $instructions by case ID */
$results = static function (array $instructions) use ($work): string {
	$directory = $work . '/results-' . bin2hex(random_bytes(4));
	mkdir($directory);
	foreach (array_keys($instructions) as $index => $id) {
		file_put_contents($directory . "/$index.json", json_encode([
			'id' => $id,
			'metrics' => ['instructions' => $instructions[$id], 'cycles' => 1_000_000, 'memory' => 1_000_000],
		], JSON_THROW_ON_ERROR));
	}

	return $directory;
};

$summary = static fn (array $base, array $head): array => $run(
	[__DIR__ . '/compare.php', '--markdown', $results($base), $results($head)],
);

[$code, $output] = $summary(['A' => 1_000_000, 'B' => 1_000_000], ['A' => 1_003_000, 'B' => 997_000]);
$check(
	'cases at the limit are not warned of',
	$code === 0 && !str_contains($output, 'WARNING') && str_contains($output, 'No case differs by more than ±0.3 %'),
	$output,
);

[$code, $output] = $summary(
	['A' => 1_000_000, 'B' => 1_000_000, 'C' => 1_000_000],
	['A' => 1_003_100, 'B' => 996_900, 'C' => 1_000_000],
);
$check(
	'cases past the limit are warned of either way, without failing',
	$code === 0 && str_contains(
		$output,
		"> [!WARNING]\n> 2 of 3 cases differ by more than ±0.3 % of their instructions: A +0.31 %, B -0.31 %.\n",
	),
	$output,
);

[$code, $output] = $summary(['A' => 1_000_000, 'Gone' => 1_000_000], ['A' => 1_000_000, 'New' => 1_000_000]);
$check(
	'a case only one run has is listed without a change',
	$code === 0
		&& str_contains($output, '| `Gone` | 1,000,000 | - |  |')
		&& str_contains($output, '| `New` | - | 1,000,000 |  |'),
	$output,
);

mkdir($work . '/benchmarks');
file_put_contents($work . '/benchmarks/DriftBench.php', <<<'PHP'
	<?php declare(strict_types = 1);

	use Tally\Attribute\DataProvider;
	use Tally\Attribute\ExpectedFor;

	final class DriftBench
	{

		public static function sets(): iterable
		{
			yield 'drifted' => [1];
			yield 'slower' => [2];
		}

		#[DataProvider('sets')]
		#[ExpectedFor(dataSet: 'drifted', instructions: '1.000M', cycles: '1.000M', memory: '976.6KiB')]
		#[ExpectedFor(dataSet: 'slower', instructions: '1.000M', cycles: '1.000M', memory: '976.6KiB')]
		public function benchDrift(int $set): void
		{
		}

	}
	PHP);
file_put_contents($work . '/tally.php', sprintf(
	'<?php return (require %s)->withPaths([%s]);',
	var_export(__DIR__ . '/accept.php', true),
	var_export($work . '/benchmarks', true),
));
[$code, $output] = $run([
	$tally,
	'accept',
	'--config=' . $work . '/tally.php',
	$results(['DriftBench::benchDrift@drifted' => 1_010_000, 'DriftBench::benchDrift@slower' => 1_100_000]),
]);
$accepted = (string) file_get_contents($work . '/benchmarks/DriftBench.php');
$check(
	'a case inside the tolerance is accepted as one outside it',
	$code === 0
		&& str_contains($accepted, "'drifted', instructions: '1.010M'")
		&& str_contains($accepted, "'slower', instructions: '1.100M'"),
	$output . "\n" . $accepted,
);

echo $failed === 0 ? "All passed.\n" : "$failed failed.\n";
exit($failed === 0 ? 0 : 1);
