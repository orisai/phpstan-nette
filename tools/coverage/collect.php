#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/collect.php <parts dir> <profile> <executed.json>
// Unites the parts of one run into the executed lines of each file, keyed src/<path> for the own sources and
// <package>:src/<path> for the orisai packages in any vendor directory.

[, $partsDir, $profile, $outFile] = $argv;
ini_set('memory_limit', '-1');

$executed = [];
$kinds = [];
$failures = [];
$phpstan = 0;
$phpstanEmpty = 0;
$parts = glob($partsDir . '/*.part');
foreach ($parts === false ? [] : $parts as $file) {
	$content = file_get_contents($file);
	$part = $content === false ? false : @unserialize($content, ['allowed_classes' => false]);
	if (!is_array($part) || !is_array($part['executed'] ?? null)) {
		$failures[] = $file;
		continue;
	}

	$argv = is_array($part['argv'] ?? null) ? $part['argv'] : [];
	$script = basename((string) ($argv[0] ?? ''));
	$kind = $script === 'phpstan' ? 'phpstan ' . ($argv[1] ?? '') : $script;
	$kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
	if ($script === 'phpstan') {
		$phpstan++;
		if ($part['executed'] === []) {
			$phpstanEmpty++;
		}
	}

	foreach ($part['executed'] as $path => $lines) {
		if (preg_match('~^vendor[^/]*/(orisai/phpstan-[a-z]+)/(src/.+)$~', $path, $match) === 1) {
			$path = $match[1] . ':' . $match[2];
		} elseif (strncmp($path, 'src/', 4) !== 0) {
			continue;
		}

		foreach ($lines as $line) {
			$executed[$path][$line] = true;
		}
	}
}

if ($failures !== []) {
	fwrite(STDERR, sprintf("%d of %d parts are unreadable:\n%s\n", count($failures), count($parts), implode("\n", $failures)));
	exit(1);
}

if ($phpstan > 0 && $phpstan === $phpstanEmpty) {
	fwrite(STDERR, sprintf("None of the %d PHPStan processes executed a line of src/: is pcov on in them?\n", $phpstan));
	exit(1);
}

ksort($executed);
$files = [];
foreach ($executed as $path => $lines) {
	$lines = array_keys($lines);
	sort($lines);
	$files[$path] = $lines;
}

ksort($kinds);
file_put_contents($outFile, json_encode([
	'profile' => $profile,
	'processes' => $kinds,
	'executed' => $files,
], JSON_UNESCAPED_SLASHES) . "\n");

printf("%d processes (%s), %d files with executed lines -> %s\n", count($parts), implode(', ', array_map(
	static fn (string $kind, int $count): string => $count . ' ' . $kind,
	array_keys($kinds),
	$kinds,
)), count($files), $outFile);
