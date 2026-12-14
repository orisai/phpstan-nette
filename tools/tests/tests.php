<?php declare(strict_types = 1);

// Usage: php tools/tests/tests.php
// Runs tools/tests/run.php in temporary projects, with a stub of PHPStan's phar.

$runner = __DIR__ . '/run.php';
$work = sys_get_temp_dir() . '/orisai-tests-runner-' . bin2hex(random_bytes(4));
mkdir($work);
register_shutdown_function(static function () use ($work): void {
	exec('rm -rf ' . escapeshellarg($work));
});

$phar = $work . '/phpstan.phar';
$stub = $work . '/TurboExtensionSelector.php';
file_put_contents($stub, '<?php namespace PHPStan\Turbo; final class TurboExtensionSelector'
	. ' { public static function findExtension(string $phar): ?string { return null; } }');
exec(sprintf(
	'%s -d phar.readonly=0 -r %s',
	escapeshellarg(PHP_BINARY),
	escapeshellarg(sprintf(
		'$p = new Phar(%s); $p->addFile(%s, "src/Turbo/TurboExtensionSelector.php"); $p->setStub("<?php __HALT_COMPILER();");',
		var_export($phar, true),
		var_export($stub, true),
	)),
), $output, $code);
if ($code !== 0) {
	fwrite(STDERR, "Cannot build the stub phar.\n");
	exit(1);
}

/**
 * Runs the runner in a fresh project with a PHP script as the command.
 *
 * @param list<string> $existing logs the project already holds
 * @param bool $tty whether the runner's output is a terminal
 * @return array{int, string, string, list<string>} exit code, output, project directory, the failed logs after
 */
$run = static function (string $script, array $existing = [], bool $tty = false) use ($runner, $phar, $work): array {
	$project = $work . '/project-' . bin2hex(random_bytes(4));
	mkdir($project . '/var/tests/failed', 0777, true);
	foreach ($existing as $name) {
		file_put_contents($project . '/var/tests/failed/' . $name, "old\n");
	}

	file_put_contents($project . '/command.php', $script);
	$out = $tty ? ['pty'] : ['pipe', 'w'];
	$process = proc_open(
		[PHP_BINARY, $runner, $phar, PHP_BINARY, $project . '/command.php'],
		[0 => ['pipe', 'r'], 1 => $out, 2 => $tty ? ['pty'] : ['pipe', 'w']],
		$pipes,
		$project,
	);
	if ($process === false) {
		throw new RuntimeException('Cannot start the runner.');
	}

	fclose($pipes[0]);
	$output = '';
	if ($tty) {
		while (($chunk = @fread($pipes[1], 8_192)) !== false && $chunk !== '') {
			$output .= $chunk;
		}
	} else {
		$output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
	}

	foreach ($pipes as $index => $pipe) {
		if ($index !== 0) {
			@fclose($pipe);
		}
	}

	$code = proc_close($process);
	$logs = array_map('basename', glob($project . '/var/tests/failed/*.log') ?: []);
	sort($logs);

	return [$code, $output, $project, $logs];
};

$failures = 0;
$test = static function (string $name, callable $body) use (&$failures): void {
	try {
		$body();
		echo "ok - $name\n";
	} catch (Throwable $e) {
		$failures++;
		echo "not ok - $name\n# " . str_replace("\n", "\n# ", $e->getMessage()) . "\n";
	}
};
$same = static function ($expected, $actual): void {
	if ($expected !== $actual) {
		throw new RuntimeException(sprintf("expected %s\nactual %s", var_export($expected, true), var_export($actual, true)));
	}
};
$contains = static function (string $needle, string $haystack): void {
	if (strpos($haystack, $needle) === false) {
		throw new RuntimeException(sprintf("no %s in\n%s", var_export($needle, true), $haystack));
	}
};
$lastLine = static fn (string $output): string => (string) array_slice(explode("\n", trim(str_replace("\r", '', $output))), -1)[0];

$test('a passing run prints its output and leaves no log', static function () use ($run, $same, $contains): void {
	[$code, $output, , $logs] = $run('<?php echo "all passed\n";');
	$same(0, $code);
	$contains('all passed', $output);
	$same(false, strpos($output, 'Warning') !== false || strpos($output, 'The output of the failed run') !== false);
	$same([], $logs);
});

$test('a failing run keeps its output in a log its last line names', static function () use ($run, $same, $contains, $lastLine): void {
	[$code, $output, $project, $logs] = $run('<?php echo "one passed\n"; fwrite(STDERR, "one failed\n"); exit(3);');
	$same(3, $code);
	$same(1, count($logs));
	$name = 'var/tests/failed/' . $logs[0];
	$same('The output of the failed run: ' . $name, $lastLine($output));
	$lines = explode("\n", trim((string) file_get_contents($project . '/' . $name)));
	$contains('# profile default: ', $lines[0]);
	$contains('command.php', $lines[0]);
	$contains('one passed', implode("\n", $lines));
	$contains('one failed', implode("\n", $lines));
	$same('# exit code 3', $lines[count($lines) - 1]);
});

$test('a failed run keeps the newest logs only', static function () use ($run, $same): void {
	$existing = [];
	for ($i = 10; $i < 22; $i++) {
		$existing[] = sprintf('20000101T0000%dZ-1.log', $i);
	}

	[$code, , , $logs] = $run('<?php exit(1);', $existing);
	$same(1, $code);
	$same(10, count($logs));
	$same(array_slice($existing, 3), array_slice($logs, 0, 9));
});

$test('a run interrupted by a signal keeps its log', static function () use ($run, $same, $contains): void {
	[$code, , $project, $logs] = $run('<?php posix_kill(posix_getppid(), SIGTERM); usleep(500000); echo "after the signal\n";');
	$same(1, count($logs));
	$same(true, $code !== 0);
	$log = (string) file_get_contents($project . '/var/tests/failed/' . $logs[0]);
	$contains('interrupted by signal ' . SIGTERM, $log);
});

$test('on a terminal the command keeps its terminal and the log holds plain text', static function () use ($run, $same, $contains): void {
	[$code, $output, $project, $logs] = $run(
		'<?php echo stream_isatty(STDOUT) ? "\e[31mterminal\e[0m\n" : "no terminal\n"; exit(2);',
		[],
		true,
	);
	$same(2, $code);
	$contains("\e[31mterminal\e[0m", $output);
	$log = (string) file_get_contents($project . '/var/tests/failed/' . $logs[0]);
	$contains("\nterminal\n", $log);
	$same(false, strpos($log, "\e") !== false || strpos($log, "\r") !== false);
});

echo $failures === 0 ? "All passed.\n" : "$failures failed.\n";
exit($failures === 0 ? 0 : 1);
