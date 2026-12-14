<?php declare(strict_types = 1);

// auto_prepend_file of make coverage: records the lines of src/ (and of the orisai packages in vendor) a process
// executes into a part, every PHP process of the run: paratest's workers, the spawned PHPStan and its workers.

(static function (): void {
	$directory = getenv('COVERAGE_PARTS_DIR');
	if ($directory === false || $directory === '') {
		return;
	}

	$turbocov = function_exists('turbocov\start');
	if ($turbocov) {
		\turbocov\start();
	} elseif (function_exists('pcov\start')) {
		\pcov\start();
	} else {
		return;
	}

	register_shutdown_function(static function () use ($directory, $turbocov): void {
		if ($turbocov) {
			$data = \turbocov\stop();
		} else {
			\pcov\stop();
			$data = \pcov\collect(\pcov\all);
		}

		$root = dirname(__DIR__, 2) . '/';
		$executed = [];
		foreach ($data as $file => $lines) {
			if (strncmp($file, $root, strlen($root)) !== 0) {
				continue;
			}

			$hit = [];
			foreach ($lines as $line => $status) {
				if ($status > 0) {
					$hit[] = $line;
				}
			}

			if ($hit !== []) {
				$executed[substr($file, strlen($root))] = $hit;
			}
		}

		file_put_contents(sprintf('%s/%d-%s.part', $directory, getmypid(), bin2hex(random_bytes(4))), serialize([
			'argv' => $_SERVER['argv'] ?? [],
			'executed' => $executed,
		]));
	});
})();
