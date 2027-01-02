<?php declare(strict_types = 1);

require __DIR__ . '/autoload.php';

// A dependency of the coding standard installs a phpdoc-parser of its own version next to PHPStan's bundled one;
// a PHPStan run loads the bundled one first, so the tests must too.
spl_autoload_register(static function (string $class): void {
	$prefix = 'PHPStan\\PhpDocParser\\';
	if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
		return;
	}

	$file = 'phar://' . dirname(__DIR__) . '/' . getenv('COMPOSER_VENDOR_DIR')
		. '/phpstan/phpstan/phpstan.phar/vendor/phpstan/phpdoc-parser/src/'
		. strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
	if (is_file($file)) {
		require $file;
	}
}, true, true);

require __DIR__ . '/Doubles/Forms/functions.php';

// PHPStan changes its output inside a coding agent (PHPStan\Internal\AgentDetector::ENV_VARS, phpstan 2.2.16).
foreach ([
	'AUGMENT_AGENT',
	'AMP_CURRENT_THREAD_ID',
	'AI_AGENT',
	'CURSOR_TRACE_ID',
	'CURSOR_AGENT',
	'GEMINI_CLI',
	'CODEX_SANDBOX',
	'CODEX_THREAD_ID',
	'OPENCODE_CLIENT',
	'OPENCODE',
	'CLAUDECODE',
	'CLAUDE_CODE',
	'REPL_ID',
] as $agentVariable) {
	putenv($agentVariable);
	unset($_SERVER[$agentVariable], $_ENV[$agentVariable]);
}
