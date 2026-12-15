#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/text/check.php [--base=<baseline.json of the base revision>] [--baseline]
// Checks the comments and docs of the paths of tools/text/config.json against the rules of Text::Rules; fails on a
// violation tools/text/baseline.json does not hold, on an entry that matches none and on an entry the base lacks.
// --baseline rewrites the baseline to the current violations.
// TEXT_PRIVATE_WORDS names a file outside the repository with the private names, one per line; unset skips the rule.

use OrisaiText\Text;

require __DIR__ . '/Text.php';

$root = dirname(__DIR__, 2);
$baselineFile = 'tools/text/baseline.json';
$base = null;
$write = false;
foreach (array_slice($argv, 1) as $argument) {
	if (preg_match('~^--base=(.*)$~', $argument, $match) === 1) {
		$base = $match[1];
	} elseif ($argument === '--baseline') {
		$write = true;
	} else {
		fwrite(STDERR, "Usage: tools/text/check.php [--base=<file>] [--baseline]\n");
		exit(2);
	}
}

$config = json_decode((string) file_get_contents(__DIR__ . '/config.json'), true);
$privateWords = null;
$wordsFile = getenv('TEXT_PRIVATE_WORDS');
if ($wordsFile === false || $wordsFile === '') {
	echo "private-name: skipped, TEXT_PRIVATE_WORDS names no file of private names.\n";
} elseif (!is_file($wordsFile)) {
	fwrite(STDERR, sprintf("TEXT_PRIVATE_WORDS names %s, which is no file.\n", $wordsFile));
	exit(2);
} else {
	$privateWords = Text::privateWords((string) file_get_contents($wordsFile));
}

$violations = Text::scan($root, $config, $privateWords);
if ($write) {
	file_put_contents($root . '/' . $baselineFile, Text::writeBaseline($violations));
	printf("%s: %d entries written.\n", $baselineFile, count(array_filter($violations, static fn (array $violation): bool => !in_array($violation['rule'], Text::NeverBaselined, true))));
	exit(0);
}

try {
	$baseline = Text::baseline((string) @file_get_contents($root . '/' . $baselineFile), $baselineFile);
	$baseBaseline = $base !== null && is_file($base) ? Text::baseline((string) file_get_contents($base), 'the base revision\'s ' . $baselineFile) : null;
} catch (RuntimeException $e) {
	fwrite(STDERR, $e->getMessage() . "\n");
	exit(2);
}

$failures = Text::check($violations, $baseline, $baseBaseline, $baselineFile);
foreach ($failures as $failure) {
	fwrite(STDERR, $failure . "\n");
}

$counts = array_count_values(array_column($violations, 'rule'));
ksort($counts);
printf(
	"%d violations (%s), %d in the baseline, %d failures%s.\n",
	count($violations),
	$counts === [] ? 'none' : implode(', ', array_map(static fn (string $rule, int $count): string => $rule . ' ' . $count, array_keys($counts), $counts)),
	count($baseline),
	count($failures),
	$baseBaseline === null ? ', no base revision to hold the baseline to' : ''
);
exit($failures === [] ? 0 : 1);
