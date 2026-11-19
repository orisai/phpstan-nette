<?php declare(strict_types = 1);

// auto_prepend_file of make coverage-clover: records the coverage of a spawned PHPStan process into a part.

(static function (): void {
	$dir = getenv('COVERAGE_PARTS_DIR');
	if ($dir === false || $dir === '' || basename($_SERVER['argv'][0] ?? '') !== 'phpstan') {
		return;
	}

	\pcov\start();
	register_shutdown_function(static function () use ($dir): void {
		\pcov\stop();
		$test = getenv('COVERAGE_TEST_ID');
		file_put_contents(sprintf('%s/%d-%s.raw', $dir, getmypid(), bin2hex(random_bytes(4))), serialize([
			'test' => $test === false || $test === '' ? null : $test,
			'argv' => $_SERVER['argv'],
			'data' => \pcov\collect(\pcov\all),
		]));
	});
})();
