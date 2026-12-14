#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: tools/tests/run.php <phpstan.phar> <command...>
// Runs the command with every temporary file of the run under var/tests, removed when it ends. The output goes to the
// terminal as it is and, as plain text, into var/tests/failed/<UTC time>-<pid>.log, which a failed run keeps.

use PHPStan\Turbo\TurboExtensionSelector;

const LEFTOVER_SECONDS = 6 * 3600;
const CONTAINERS_KEPT = 1000;
const OWN_TEMP = 'orisai-phpstan-nette-tests';
const PHPSTAN_TEMP = ['phpstan', 'phpstan-tests'];
const FAILED_KEPT = 10;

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

/**
 * @param resource $log
 */
function say($log, string $message): void
{
	fwrite(STDERR, $message . "\n");
	fwrite($log, $message . "\n");
}

/**
 * Runs the command with the terminal it would have, a pty for a stream that is one, and copies what it prints into the
 * log without the escape sequences of the terminal.
 *
 * @param list<string> $command
 * @param array<string, string> $env
 * @param resource $log
 * @return array{int, int|null} the exit code and the signal that interrupted the run
 */
function runLogged(array $command, array $env, $log): array
{
	$outTty = stream_isatty(STDOUT);
	$errTty = stream_isatty(STDERR);
	$process = proc_open(
		$command,
		[STDIN, $outTty ? ['pty'] : ['pipe', 'w'], $errTty ? ['pty'] : ['pipe', 'w']],
		$pipes,
		null,
		$env,
	);
	if ($process === false) {
		return [1, null];
	}

	$interrupted = null;
	if (function_exists('pcntl_async_signals')) {
		pcntl_async_signals(true);
		foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
			pcntl_signal($signal, static function (int $signal) use (&$interrupted, $process): void {
				$interrupted = $signal;
				// A terminal's Ctrl+C reaches the command itself, a signal sent to the runner alone does not.
				if ($signal !== SIGINT) {
					proc_terminate($process, $signal);
				}
			});
		}
	}

	$targets = [1 => STDOUT, 2 => STDERR];
	if ($outTty && $errTty) {
		// Both ends of one pty: what the command prints to either comes out of the first.
		unset($targets[2]);
	}

	$open = [];
	foreach ($targets as $fd => $target) {
		stream_set_blocking($pipes[$fd], false);
		$open[$fd] = $pipes[$fd];
	}

	$status = null;
	$quiet = 0;
	while ($open !== []) {
		$read = array_values($open);
		$write = null;
		$except = null;
		$ready = @stream_select($read, $write, $except, 0, 100_000);
		$data = false;
		foreach ($ready === false ? [] : $read as $pipe) {
			$fd = (int) array_search($pipe, $open, true);
			$chunk = @fread($pipe, 65_536);
			if ($chunk === false || ($chunk === '' && feof($pipe))) {
				unset($open[$fd]);

				continue;
			}

			if ($chunk !== '') {
				$data = true;
				fwrite($targets[$fd], $chunk);
				fwrite($log, plain($chunk));
			}
		}

		if ($status === null) {
			$state = proc_get_status($process);
			if (!$state['running']) {
				$status = $state['signaled'] ? 128 + $state['termsig'] : $state['exitcode'];
			}
		} else {
			// A process the command started may hold the output open after the command ended.
			$quiet = $data ? 0 : $quiet + 1;
			if ($quiet >= 3) {
				break;
			}
		}
	}

	while ($status === null) {
		$state = proc_get_status($process);
		if (!$state['running']) {
			$status = $state['signaled'] ? 128 + $state['termsig'] : $state['exitcode'];
		} else {
			usleep(10_000);
		}
	}

	foreach ($pipes as $pipe) {
		fclose($pipe);
	}

	proc_close($process);

	return [$status, $interrupted];
}

/** Text a terminal prints, without its colours and cursor moves. */
function plain(string $output): string
{
	return str_replace("\r\n", "\n", (string) preg_replace('#\e(\[[0-9;?]*[ -/]*[@-~]|\][^\a\e]*(\a|\e\\\\)|[@-Z\\\\-_])#', '', $output));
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

$failed = 'var/tests/failed';
makeDirectory(getcwd() . '/' . $failed);
$logName = $failed . '/' . gmdate('Ymd\THis\Z') . '-' . getmypid() . '.log';
$log = fopen(getcwd() . '/' . $logName, 'w');
if ($log === false) {
	fail(sprintf('Cannot create %s.', $logName));
}

$composer = (string) getenv('COMPOSER');
fwrite($log, sprintf(
	"# profile %s: %s\n",
	preg_match('~^composer\.(.+)\.json$~', $composer, $match) === 1 ? $match[1] : 'default',
	implode(' ', array_map('escapeshellarg', $command)),
));

$env = getenv();
$env['PHP_INI_SCAN_DIR'] = ':' . $run . '/ini' . ($coverageIni !== '' ? ':' . $coverageIni : '');
$env['TMPDIR'] = $run . '/tmp';
[$status, $interrupted] = runLogged($command, $env, $log);

$left = array_diff(scandir($run . '/tmp') ?: [], ['.', '..', OWN_TEMP], PHPSTAN_TEMP);
$left = array_merge($left, array_map(
	static fn (string $entry): string => OWN_TEMP . '/' . $entry,
	array_diff(is_dir($run . '/tmp/' . OWN_TEMP) ? scandir($run . '/tmp/' . OWN_TEMP) ?: [] : [], ['.', '..']),
));

if ($containers !== null) {
	$compiled = count(array_diff(glob($containers . '/*.php') ?: [], $containersBefore));
	say($log, sprintf('Test containers compiled by this run: %d, kept from earlier runs: %d.', $compiled, count($containersBefore)));
}

remove($run);

if ($left !== []) {
	say($log, sprintf("Temporary files left by the run, create them through Toolkit\\TempDirectory:\n%s", implode("\n", $left)));
	$status = $status === 0 ? 1 : $status;
}

if ($interrupted !== null && $status === 0) {
	$status = 128 + $interrupted;
}

fwrite($log, sprintf("# exit code %d%s\n", $status, $interrupted !== null ? sprintf(', interrupted by signal %d', $interrupted) : ''));
fclose($log);
if ($status === 0) {
	unlink(getcwd() . '/' . $logName);
} else {
	$logs = glob(getcwd() . '/' . $failed . '/*.log') ?: [];
	sort($logs, SORT_STRING);
	foreach (array_slice($logs, 0, max(0, count($logs) - FAILED_KEPT)) as $old) {
		@unlink($old);
	}

	fwrite(STDERR, sprintf("The output of the failed run: %s\n", $logName));
}

exit($status);
