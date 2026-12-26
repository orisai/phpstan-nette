#!/usr/bin/env php
<?php declare(strict_types = 1);

// Counts the benchmarks' instructions by the processor's own counter, without Valgrind, in several checkouts at once,
// and compares each with the first: tools/tally/native.php [--filter=<regex>] [--runs=2] [--jobs=<n>] <base> <head>...
// A checkout is a directory with its dependencies installed, or a commit, which gets a copy of this one's.

use PHPStan\Process\Restart\OpcacheSettings;
use Tally\Attribute\DataProvider;
use Tally\Attribute\Warmup;
use Tally\ScratchDirectory;

const COUNTER_CALL = ['x86_64' => 298, 'aarch64' => 241];

$fail = static function (string $message): void {
	fwrite(STDERR, $message . "\n");
	exit(2);
};

$load = static function (string $root): void {
	require $root . '/tools/tally/vendor/autoload.php';
	require $root . '/tests/bootstrap.php';
};

/** Prints the cases of the checkout, a line each: class, method, data set (- for a case without) */
$list = static function (string $root) use ($load): void {
	$load($root);
	foreach (glob($root . '/tests/Benchmark/*Bench.php') ?: [] as $file) {
		$class = new ReflectionClass('Tests\OriPhpstan\Nette\Benchmark\\' . basename($file, '.php'));
		foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if (!str_starts_with($method->getName(), 'bench')) {
				continue;
			}

			$provider = $method->getAttributes(DataProvider::class)[0] ?? null;
			$sets = $provider === null
				? ['-' => []]
				: iterator_to_array($class->getMethod($provider->newInstance()->method)->invoke(null));
			foreach (array_keys($sets) as $set) {
				echo $class->getShortName(), "\t", $method->getName(), "\t", $set, "\n";
			}
		}
	}
};

/** Runs a case and prints its instructions and the memory it added at the peak */
$count = static function (
	string $root,
	string $directory,
	string $class,
	string $method,
	string $set
) use (
	$load,
	$fail
): void {
	$load($root);
	$name = 'Tests\OriPhpstan\Nette\Benchmark\\' . $class;
	$reflection = new ReflectionMethod($name, $method);
	$provider = $reflection->getAttributes(DataProvider::class)[0] ?? null;
	$arguments = $provider === null
		? []
		: iterator_to_array([$name, $provider->newInstance()->method]())[$set];
	$bench = new $name(new ScratchDirectory($directory));
	if (method_exists($bench, 'boot')) {
		$bench->boot(...$arguments);
	}

	$warmup = $reflection->getAttributes(Warmup::class)[0] ?? null;
	for ($i = $warmup === null ? 0 : $warmup->newInstance()->calls; $i > 0; $i--) {
		$bench->$method(...$arguments);
	}

	$libc = FFI::cdef('long syscall(long number, ...); long read(int fd, void *buffer, size_t count);');
	$attributes = $libc->new('unsigned char[128]');
	FFI::memset($attributes, 0, 128);
	$libc->cast('uint32_t *', FFI::addr($attributes[0]))[1] = 112;
	$fields = $libc->cast('uint64_t *', FFI::addr($attributes[0]));
	// PERF_COUNT_HW_INSTRUCTIONS of the process, without the kernel and the hypervisor
	$fields[1] = 1;
	$fields[5] = 1 << 5 | 1 << 6;
	$counter = $libc->syscall(COUNTER_CALL[php_uname('m')] ?? 0, FFI::addr($attributes), 0, -1, -1, 0);
	if ($counter < 0) {
		$fail('The processor\'s counter cannot be read: see /proc/sys/kernel/perf_event_paranoid (2 or less).');
	}

	$value = $libc->new('uint64_t');
	$libc->read($counter, FFI::addr($value), 8);
	$before = $value->cdata;
	$memory = memory_get_usage();
	memory_reset_peak_usage();
	$bench->$method(...$arguments);
	$libc->read($counter, FFI::addr($value), 8);
	echo $value->cdata - $before, ' ', memory_get_peak_usage() - $memory;
};

$arguments = array_slice($argv, 1);
if (($arguments[0] ?? null) === '--list') {
	$list($arguments[1]);
	exit(0);
}

if (($arguments[0] ?? null) === '--case') {
	$count(...array_slice($arguments, 1));
	exit(0);
}

$options = ['filter' => '', 'runs' => '2', 'jobs' => (string) max(1, intdiv((int) shell_exec('nproc'), 2))];
$checkouts = [];
foreach ($arguments as $argument) {
	if (preg_match('~^--(filter|runs|jobs)=(.+)$~', $argument, $option) === 1) {
		$options[$option[1]] = $option[2];
	} else {
		$checkouts[] = $argument;
	}
}

if (count($checkouts) < 2) {
	$fail('Usage: native.php [--filter=<regex>] [--runs=2] [--jobs=<n>] <base> <head>...');
}

$project = dirname(__DIR__, 2);
$work = $project . '/var/tally/native';
exec('rm -rf ' . escapeshellarg($work));
mkdir($work, 0777, true);
register_shutdown_function(static fn () => exec('rm -rf ' . escapeshellarg($work)));

$roots = [];
foreach ($checkouts as $index => $checkout) {
	if (is_dir($checkout)) {
		$roots[] = (string) realpath($checkout);

		continue;
	}

	$roots[] = $root = $work . '/checkout-' . $index;
	$git = 'GIT_INDEX_FILE=' . escapeshellarg($work . '/index') . ' git -C ' . escapeshellarg($project) . ' ';
	passthru(
		$git . 'read-tree ' . escapeshellarg($checkout . '^{commit}')
			. ' && ' . $git . 'checkout-index --all --prefix=' . escapeshellarg($root . '/')
			. ' && cp -r ' . escapeshellarg($project . '/vendor') . ' ' . escapeshellarg($root)
			. ' && cp -r ' . escapeshellarg($project . '/tools/tally/vendor') . ' ' . escapeshellarg($root . '/tools/tally'),
		$code,
	);
	if ($code !== 0) {
		$fail('No checkout and no commit: ' . $checkout);
	}
}

require $project . '/tests/bootstrap.php';
$php = [PHP_BINARY];
foreach ([...OpcacheSettings::getIniEntries(), 'memory_limit=-1', 'zend.enable_gc=0', 'ffi.enable=1'] as $entry) {
	$php[] = '-d';
	$php[] = $entry;
}

$queue = [];
for ($run = (int) $options['runs']; $run > 0; $run--) {
	foreach ($roots as $index => $root) {
		exec(implode(' ', array_map('escapeshellarg', [...$php, __FILE__, '--list', $root])), $cases, $code);
		if ($code !== 0) {
			$fail('No benchmarks in ' . $root . '.');
		}

		foreach ($cases as $case) {
			$case = explode("\t", $case);
			$id = sprintf('Tests\OriPhpstan\Nette\Benchmark\%s::%s', $case[0], $case[1])
				. ($case[2] === '-' ? '' : '@' . $case[2]);
			if (preg_match('~' . $options['filter'] . '~', $id) === 1) {
				$scratch = $work . '/scratch-' . count($queue);
				mkdir($scratch);
				$queue[] = [$index, $id, [...$php, __FILE__, '--case', $root, $scratch, ...$case]];
			}
		}

		$cases = [];
	}
}

/** @var array<int, array<string, array{instructions: int, memory: int}>> $results the fewest of the runs */
$results = [];
$running = [];
while ($queue !== [] || $running !== []) {
	while ($queue !== [] && count($running) < (int) $options['jobs']) {
		[$index, $id, $command] = array_shift($queue);
		$output = tmpfile();
		$process = proc_open($command, [STDIN, $output, STDERR], $pipes, $roots[$index]);
		$running[] = [$index, $id, $process, $output];
	}

	usleep(50_000);
	foreach ($running as $key => [$index, $id, $process, $output]) {
		$status = proc_get_status($process);
		if ($status['running']) {
			continue;
		}

		unset($running[$key]);
		rewind($output);
		if ($status['exitcode'] !== 0 || fscanf($output, '%d %d', $instructions, $memory) !== 2) {
			$fail(sprintf('%s failed in %s.', $id, $roots[$index]));
		}

		$known = $results[$index][$id] ?? ['instructions' => PHP_INT_MAX, 'memory' => PHP_INT_MAX];
		$results[$index][$id] = [
			'instructions' => min($known['instructions'], $instructions),
			'memory' => min($known['memory'], $memory),
		];
	}
}

foreach ($results as $index => $cases) {
	mkdir($work . '/' . $index);
	foreach (array_keys($cases) as $number => $id) {
		file_put_contents(
			$work . '/' . $index . '/' . $number . '.json',
			json_encode(['id' => $id, 'metrics' => $cases[$id]], JSON_THROW_ON_ERROR),
		);
	}
}

for ($index = 1; $index < count($checkouts); $index++) {
	echo "\n", $checkouts[0], ' -> ', $checkouts[$index], "\n";
	passthru(implode(' ', array_map(
		'escapeshellarg',
		[PHP_BINARY, __DIR__ . '/compare.php', $work . '/0', $work . '/' . $index],
	)));
}
