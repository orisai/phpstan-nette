#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/tests/ini.php <phpstan.phar> <run directory>

use PHPStan\Turbo\TurboExtensionSelector;

[, $phar, $runDir] = $argv;
$phar = realpath($phar);
require 'phar://' . $phar . '/src/Turbo/TurboExtensionSelector.php';

$lines = [];

if (extension_loaded('Zend OPcache')) {
	// Every PHP process of the run shares the compiled scripts; the timestamp checks keep the scratch files a test
	// rewrites from being served stale.
	$lines[] = 'opcache.enable=1';
	$lines[] = 'opcache.enable_cli=1';
	$lines[] = 'opcache.file_cache="' . $runDir . '/opcache"';
	$lines[] = 'opcache.file_cache_only=1';
	$lines[] = 'opcache.validate_timestamps=1';
	$lines[] = 'opcache.revalidate_freq=0';
	if (PHP_VERSION_ID >= 80000) {
		$lines[] = 'opcache.jit=disable';
	}

	if (!is_dir($runDir . '/opcache') && !mkdir($runDir . '/opcache', 0777, true)) {
		fwrite(STDERR, sprintf("Cannot create %s/opcache.\n", $runDir));
		exit(1);
	}
}

// PHPStan's restart would load the extension in a process of its own and set up OPcache without the shared cache.
$turbo = TurboExtensionSelector::findExtension($phar);
if ($turbo !== null) {
	$lines[] = 'extension="' . $turbo . '"';
	$lines[] = 'phpstan.restarted=1';
}

if (!is_dir($runDir . '/ini') && !mkdir($runDir . '/ini', 0777, true)) {
	fwrite(STDERR, sprintf("Cannot create %s/ini.\n", $runDir));
	exit(1);
}

file_put_contents($runDir . '/ini/tests.ini', implode("\n", $lines) . "\n");
