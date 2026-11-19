#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/coverage/ini.php <phpstan.phar> <ini file>

use PHPStan\Turbo\TurboExtensionSelector;

if (!extension_loaded('pcov')) {
	fwrite(STDERR, sprintf("Coverage needs pcov, which %s (PHP %s) does not load.\n", PHP_BINARY, PHP_VERSION));
	exit(1);
}

[, $phar, $iniFile] = $argv;
$phar = realpath($phar);
require 'phar://' . $phar . '/src/Turbo/TurboExtensionSelector.php';

$lines = [
	'pcov.enabled=1',
	'pcov.directory="' . dirname(__DIR__, 2) . '/src"',
	'auto_prepend_file="' . __DIR__ . '/prepend.php"',
	// Skips PHPStan's restart, which would turn pcov off.
	'phpstan.restarted=1',
];

// PHPStan's restart would load it; without it there is no fork mode and the analyses run much slower.
$turbo = TurboExtensionSelector::findExtension($phar);
if ($turbo !== null) {
	$lines[] = 'extension="' . $turbo . '"';
}

file_put_contents($iniFile, implode("\n", $lines) . "\n");
