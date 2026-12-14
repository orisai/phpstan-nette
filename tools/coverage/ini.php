#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/ini.php <phpstan.phar> <ini file>
// The driver: pcov; turbocov when COVERAGE_TURBOCOV names its .so (or "loaded", when php.ini loads it). turbocov
// refuses an OPcache with the optimizer on, which PHPStan's spawned workers and SpawnedRunner's subprocesses enable.

use PHPStan\Turbo\TurboExtensionSelector;

[, $phar, $iniFile] = $argv;
$phar = realpath($phar);
$root = dirname(__DIR__, 2);
$turbocov = (string) getenv('COVERAGE_TURBOCOV');
if ($turbocov === '' && !extension_loaded('pcov')) {
	fwrite(STDERR, sprintf("Coverage needs pcov, which %s (PHP %s) does not load.\n", PHP_BINARY, PHP_VERSION));
	exit(1);
}

// The own src/ and the src/ of the orisai PHPStan packages in any vendor directory, nothing else.
$lines = [];
if ($turbocov !== '') {
	if ($turbocov !== 'loaded') {
		$lines[] = 'extension="' . $turbocov . '"';
	}

	$paths = glob($root . '/vendor*/orisai/phpstan-*/src', GLOB_ONLYDIR);
	$lines[] = 'turbocov.enabled=1';
	$lines[] = 'turbocov.collect_paths="' . implode(':', array_merge([$root . '/src'], $paths === false ? [] : $paths)) . '"';
} else {
	$lines[] = 'pcov.enabled=1';
	$lines[] = 'pcov.directory="' . $root . '"';
	$lines[] = 'pcov.exclude="~^(?!' . preg_quote($root, '~') . '/(src|vendor[^/]*/orisai/phpstan-[a-z]+/src)/)~"';
}

$lines[] = 'auto_prepend_file="' . __DIR__ . '/prepend.php"';
// Skips PHPStan's restart, which would start PHPStan again without this ini.
$lines[] = 'phpstan.restarted=1';

// PHPStan's restart would load it; without it there is no fork mode and the analyses run much slower.
$selector = 'phar://' . $phar . '/src/Turbo/TurboExtensionSelector.php';
if (is_file($selector)) {
	require $selector;
	$turbo = TurboExtensionSelector::findExtension($phar);
	if ($turbo !== null) {
		$lines[] = 'extension="' . $turbo . '"';
	}
}

file_put_contents($iniFile, implode("\n", $lines) . "\n");
