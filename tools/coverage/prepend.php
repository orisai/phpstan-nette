<?php declare(strict_types = 1);

// auto_prepend_file of make coverage: records the lines of src/ (and of the orisai packages in vendor) a process
// executes into a part, every PHP process of the run: paratest's workers, the spawned PHPStan and its workers.
// A worker the core's ForkedRunner forks ends with SIGKILL, so it records through orisai_trace_before_forked_exit(),
// which the runner calls right before the kill when the function exists.

if ((string) getenv('COVERAGE_PARTS_DIR') !== '' && (function_exists('turbocov\start') || function_exists('pcov\start'))) {
	function orisai_coverage_record(): void
	{
		static $recorded = false;
		if ($recorded) {
			return;
		}

		$recorded = true;
		if (function_exists('turbocov\stop')) {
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

		file_put_contents(sprintf('%s/%d-%s.part', getenv('COVERAGE_PARTS_DIR'), getmypid(), bin2hex(random_bytes(4))), serialize([
			'argv' => $_SERVER['argv'] ?? [],
			'executed' => $executed,
		]));
	}

	function orisai_trace_before_forked_exit(): void
	{
		orisai_coverage_record();
	}

	if (function_exists('turbocov\start')) {
		\turbocov\start();
	} else {
		\pcov\start();
	}

	register_shutdown_function('orisai_coverage_record');
}
