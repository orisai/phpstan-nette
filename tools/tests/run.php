#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/tests/run.php <phpstan.phar> <command...>
// Runs the command with every temporary file of the run under var/tests, removed when it ends.

use PHPStan\Turbo\TurboExtensionSelector;

const LEFTOVER_SECONDS = 6 * 3600;
const CONTAINERS_KEPT = 1000;
const OWN_TEMP = 'orisai-phpstan-nette-tests';
const PHPSTAN_TEMP = ['phpstan', 'phpstan-tests'];

function fail(string $message): void
{
	fwrite(STDERR, $message . "\n");
	exit(1);
}

function makeDirectory(string $directory): void
{
	if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
		fail(sprintf('Cannot create %s.', $directory));
	}
}

function remove(string $path): void
{
	if (is_link($path) || is_file($path)) {
		@unlink($path);

		return;
	}

	foreach (scandir($path) ?: [] as $entry) {
		if ($entry !== '.' && $entry !== '..') {
			remove($path . '/' . $entry);
		}
	}

	@rmdir($path);
}

function removeOlderThan(string $directory, string $pattern, int $seconds): void
{
	foreach (glob($directory . '/' . $pattern, GLOB_NOSORT) ?: [] as $path) {
		$modified = @filemtime($path);
		if ($modified !== false && $modified < time() - $seconds) {
			remove($path);
		}
	}
}

[, $phar] = $argv;
$command = array_slice($argv, 2);
$phar = realpath($phar);
$tests = getcwd() . '/var/tests';
if ($phar === false || $command === [] || !is_dir($tests)) {
	fail('Usage: tools/tests/run.php <phpstan.phar> <command...>, from the project root with var/tests created.');
}

// Leftovers of killed runs: older random run directories, and the scratch of direct PHPUnit runs.
removeOlderThan($tests, 'run-*', LEFTOVER_SECONDS);
removeOlderThan(sys_get_temp_dir() . '/' . OWN_TEMP, '*', LEFTOVER_SECONDS);
removeOlderThan(getcwd() . '/var/tmp/' . OWN_TEMP, '*', LEFTOVER_SECONDS);

// One run of a checkout at a time gets the fixed directory and with it the test containers compiled by earlier runs:
// PHPStan keys a container by its tmpDir and the environment, so both stay the same from run to run.
$lock = fopen($tests . '/run.lock', 'c');
if ($lock !== false && flock($lock, LOCK_EX | LOCK_NB)) {
	$run = $tests . '/run';
	if (file_exists($run)) {
		remove($run);
	}

	$containers = $tests . '/containers';
	makeDirectory($containers);
	if (count(scandir($containers) ?: []) > CONTAINERS_KEPT) {
		remove($containers);
		makeDirectory($containers);
	}

	makeDirectory($run . '/tmp/phpstan-tests/cache');
	if (!symlink($containers, $run . '/tmp/phpstan-tests/cache/nette.configurator')) {
		fail(sprintf('Cannot link %s.', $containers));
	}
} else {
	$run = $tests . '/run-' . bin2hex(random_bytes(4));
	$containers = null;
	makeDirectory($run . '/tmp');
}

$lines = ['sys_temp_dir="' . $run . '/tmp"'];
$coverageIni = (string) getenv('COVERAGE_INI_DIR');

// OPcache's optimizer drops and moves the lines pcov records, so a coverage run compiles every script without it.
if ($coverageIni === '' && extension_loaded('Zend OPcache')) {
	// Every PHP process of the run shares the compiled scripts; the timestamp checks keep the scratch files a test
	// rewrites from being served stale.
	$lines[] = 'opcache.enable=1';
	$lines[] = 'opcache.enable_cli=1';
	$lines[] = 'opcache.file_cache="' . $run . '/opcache"';
	$lines[] = 'opcache.file_cache_only=1';
	$lines[] = 'opcache.validate_timestamps=1';
	$lines[] = 'opcache.revalidate_freq=0';
	if (PHP_VERSION_ID >= 80000) {
		$lines[] = 'opcache.jit=disable';
	}

	makeDirectory($run . '/opcache');
}

require 'phar://' . $phar . '/src/Turbo/TurboExtensionSelector.php';

// PHPStan's restart would start it again without the run's ini, in a process of its own.
$turbo = TurboExtensionSelector::findExtension($phar);
if ($turbo !== null) {
	$lines[] = 'extension="' . $turbo . '"';
}

if ($turbo !== null || $coverageIni !== '') {
	$lines[] = 'phpstan.restarted=1';
}

makeDirectory($run . '/ini');
file_put_contents($run . '/ini/tests.ini', implode("\n", $lines) . "\n");

$containersBefore = $containers === null ? [] : (glob($containers . '/*.php') ?: []);

$env = getenv();
$env['PHP_INI_SCAN_DIR'] = ':' . $run . '/ini' . ($coverageIni !== '' ? ':' . $coverageIni : '');
$env['TMPDIR'] = $run . '/tmp';
$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, null, $env);
$status = $process === false ? 1 : proc_close($process);

$left = array_diff(scandir($run . '/tmp') ?: [], ['.', '..', OWN_TEMP], PHPSTAN_TEMP);
$left = array_merge($left, array_map(
	static fn (string $entry): string => OWN_TEMP . '/' . $entry,
	array_diff(is_dir($run . '/tmp/' . OWN_TEMP) ? scandir($run . '/tmp/' . OWN_TEMP) ?: [] : [], ['.', '..']),
));

if ($containers !== null) {
	$compiled = count(array_diff(glob($containers . '/*.php') ?: [], $containersBefore));
	fwrite(STDERR, sprintf("Test containers compiled by this run: %d, kept from earlier runs: %d.\n", $compiled, count($containersBefore)));
}

remove($run);

if ($left !== []) {
	fwrite(STDERR, sprintf("Temporary files left by the run, create them through Toolkit\\TempDirectory:\n%s\n", implode("\n", $left)));
	$status = $status === 0 ? 1 : $status;
}

exit($status);
