<?php declare(strict_types = 1);

// Usage: php tools/text/tests/run.php

use OrisaiText\Text;

require dirname(__DIR__) . '/Text.php';

$work = sys_get_temp_dir() . '/orisai-text-tool-' . bin2hex(random_bytes(4));
mkdir($work);
register_shutdown_function(static function () use ($work): void {
	exec('rm -rf ' . escapeshellarg($work));
});

$failed = 0;
$passed = 0;
$test = static function (string $name, callable $body) use (&$failed, &$passed): void {
	try {
		$body();
		$passed++;
	} catch (Throwable $e) {
		$failed++;
		fwrite(STDERR, sprintf("FAIL %s: %s\n", $name, $e->getMessage()));
	}
};
$same = static function ($expected, $actual, string $what = ''): void {
	if ($expected !== $actual) {
		throw new RuntimeException(sprintf(
			"%s\nexpected %s\nactual   %s",
			$what,
			var_export($expected, true),
			var_export($actual, true),
		));
	}
};

/**
 * Scans a fresh project holding the files.
 *
 * @param array<string, string> $files content by path
 * @param array<string, mixed> $config merged into a config scanning every path of the files
 * @param list<string>|null $words the private names
 * @return list<string> each violation as `<rule> <file>:<line>`
 */
$scan = static function (array $files, array $config = [], ?array $words = null) use ($work): array {
	$root = $work . '/project-' . bin2hex(random_bytes(4));
	foreach ($files as $path => $content) {
		@mkdir(dirname($root . '/' . $path), 0777, true);
		file_put_contents($root . '/' . $path, $content);
	}

	$paths = array_values(array_unique(array_map(static fn (string $path): string => explode('/', $path)[0], array_keys($files))));
	$found = [];
	foreach (Text::scan($root, $config + ['paths' => $paths], $words) as $violation) {
		$found[] = sprintf('%s %s:%d', $violation['rule'], $violation['file'], $violation['line']);
	}

	return $found;
};
$php = static fn (string $code): array => ['src/Sample.php' => "<?php declare(strict_types = 1);\n\n" . $code];

$test('comment-above-declaration: a line comment above a class, a method, a property, a constant and a function', static function () use ($scan, $php, $same): void {
	$same(
		[
			'comment-above-declaration src/Sample.php:3',
			'comment-above-declaration src/Sample.php:7',
			'comment-above-declaration src/Sample.php:10',
			'comment-above-declaration src/Sample.php:13',
			'comment-above-declaration src/Sample.php:20',
			'comment-above-declaration src/Sample.php:29',
		],
		$scan($php(<<<'PHP'
		// A sample.
		final class Sample
		{

			// A limit.
			public const Limit = 1;

			# Holds it.
			private ?int $value = null;

			/* Several lines,
			   one comment. */
			public static function make(): self
			{
				return new self();
			}

			// Above the docblock.
			/**
			 * @return list<int>
			 */
			#[Pure]
			abstract protected function items(): array;

		}

		// A function.
		function helper(): void
		{
		}
		PHP)),
	);
});

$test('comment-above-declaration: clean forms', static function () use ($scan, $php, $same): void {
	$same([], $scan($php(<<<'PHP'
	/**
	 * A sample.
	 */
	final class Sample
	{

		// A comment a blank line separates.

		public const Limit = 1;

		public function run(): void
		{
			// A comment in a body.
			$compute = static function (): int {
				return 1;
			};
			// Above a closure and a static variable.
			static $cache = [];
			// Above an arrow function.
			$twice = static fn (int $i): int => $i * 2;
			$name = Sample::class; // after code
			// Above an anonymous class.
			$object = new class {

				/** @var int */
				public $value = 1;

			};
		}

		// phpcs:ignore SlevomatCodingStandard.Classes.ClassConstantVisibility
		const Old = 2;

		// @phpstan-ignore method.unused
		private function unused(): void
		{
		}

	}
	PHP)));
});

$test('comment-above-declaration: a method of an anonymous class and an interface constant', static function () use ($scan, $php, $same): void {
	$same(
		['comment-above-declaration src/Sample.php:5', 'comment-above-declaration src/Sample.php:15'],
		$scan($php(<<<'PHP'
		$object = new class {

			// A method.
			public function run(): void
			{
			}

		};

		interface Sample
		{

			// A constant.
			const A = 1;

		}
		PHP)),
	);
});

$test('summary-length: more than two lines of prose before the tags', static function () use ($scan, $php, $same): void {
	$same(['summary-length src/Sample.php:3'], $scan($php(<<<'PHP'
	/**
	 * One.
	 * Two.
	 *
	 * Three.
	 *
	 * @param int $a a description
	 *     that runs on
	 *     and on
	 */
	function a(int $a): void
	{
	}

	/**
	 * One line,
	 * two lines.
	 *
	 * @return int a description of the value
	 *     on three lines
	 *     of a tag
	 */
	function b(): int
	{
		return 1;
	}
	PHP)));
});

$test('nullable-tag: ?Type in a tag, not in a native type nor an optional shape key', static function () use ($scan, $php, $same): void {
	$same(
		['nullable-tag src/Sample.php:4', 'nullable-tag src/Sample.php:5', 'nullable-tag src/Sample.php:6', 'nullable-tag src/Sample.php:12'],
		$scan($php(<<<'PHP'
		/**
		 * @param ?int $a
		 * @param array<string, ?int> $b
		 * @param callable(): ?string $c
		 * @param array{a?: int, b: int|null} $d is it set?
		 * @return (int|null)
		 */
		function a(?int $a, array $b, callable $c, array $d): ?int
		{
			/** @var ?int $e */
			$e = null;

			return $e;
		}
		PHP)),
	);
});

$test('wording rules: in comments and docs, not in code', static function () use ($scan, $same): void {
	$same(
		[
			'date docs/notes.md:1',
			'history-word docs/notes.md:2',
			'history-word docs/notes.md:3',
			'date docs/notes.md:4',
			'commit-hash docs/notes.md:5',
			'date src/Sample.php:3',
			'commit-hash src/Sample.php:4',
			'task-number src/Sample.php:5',
			'history-word src/Sample.php:6',
			'empty-todo src/Sample.php:7',
		],
		$scan([
			'src/Sample.php' => "<?php declare(strict_types = 1);\n\n"
				. "// Checked on 2024-03-01.\n"
				. "// Since 4fd1c2a the cache is shared.\n"
				. "// See task 12.\n"
				. "// As previously agreed.\n"
				. "// TODO\n"
				. "\$date = '2024-03-01'; \$hash = '4fd1c2a'; \$task = 'task 12';\n"
				. "// A step 2 of the procedure, used to build it, a decided condition, 0xdeadbeef1, a #4fd1c2a color.\n"
				. "// TODO: name the profile.\n",
			'docs/notes.md' => "Written on March 1, 2024.\n"
				. "The owner's ruling holds.\n"
				. "We decided to keep it.\n"
				. "Since 1 March 2024.\n"
				. "Fixed in 4fd1c2ab90.\n"
				. "Version 1.2.3, PHP 8.4, the key `Class::method#hash`.\n",
		]),
	);
});

$test('path rules: everywhere, code included', static function () use ($scan, $same): void {
	$same(
		[
			'absolute-path src/Sample.php:3',
			'scratch-path src/Sample.php:4',
			'absolute-path src/Sample.php:5',
			'scratch-path src/Sample.php:6',
			'absolute-path tools/config.json:1',
		],
		$scan([
			'src/Sample.php' => "<?php declare(strict_types = 1);\n\n"
				. "\$a = '/home/someone/project';\n"
				. "\$b = '/tmp/x/.claude/notes';\n"
				. "// See C:\\Users\\someone.\n"
				. "// Session 3f2b8c1e-0a4d-4e5f-9b6a-1c2d3e4f5a6b.\n"
				. "\$c = \$dir . '/tmp/cache'; \$d = '/tmp/phpstan'; \$e = \"%d:\\n\"; \$f = 'vendor/home/x';\n",
			'tools/config.json' => "{\"root\": \"/Users/someone/www\"}\n",
		]),
	);
});

$test('private-name: whole words from the list, any case, skipped without a list', static function () use ($scan, $same): void {
	$files = [
		'src/Sample.php' => "<?php declare(strict_types = 1);\n\n// From Zorblax.\n\$name = 'quindle-app';\n\$other = 'zorblaxian';\n",
		'docs/a.md' => "The ZORBLAX project.\n",
	];
	$same(
		['private-name docs/a.md:1', 'private-name src/Sample.php:3', 'private-name src/Sample.php:4'],
		$scan($files, [], Text::privateWords("# invented names\nzorblax\n\nquindle-app\n")),
	);
	$same([], $scan($files));
});

$test('broken-link: a missing file, a missing anchor; code, URLs and existing targets pass', static function () use ($scan, $same): void {
	$same(
		['broken-link docs/a.md:3', 'broken-link docs/a.md:3', 'broken-link docs/a.md:4', 'broken-link docs/a.md:5', 'broken-link docs/a.md:6'],
		$scan([
			'docs/a.md' => "# Title\n\n"
				. "[gone](gone.md), [anchor](b.md#missing)\n"
				. "[self](#nowhere)\n"
				. "[out](../../outside.md)\n"
				. "[ref]: b.md#also-missing\n"
				. "[b](b.md), [b's heading](b.md#the-heading-twice-1), [own](#title), [web](https://example.com), [dir](sub/)\n"
				. "`[code](gone.md)`\n```\n[fenced](gone.md)\n```\n[explicit](b.md#kept)\n",
			'docs/b.md' => "# The heading: `twice`\n\n## The heading: twice\n\n<a id=\"kept\"></a>\n",
			'docs/sub/c.md' => "Text.\n",
		], ['index' => ['roots' => ['docs/a.md'], 'docs' => ['docs/**']]]),
	);
});

$test('unreachable-doc: a doc no link from the roots reaches', static function () use ($scan, $same): void {
	$same(
		['unreachable-doc docs/internals/orphan.md:1'],
		$scan([
			'README.md' => "[docs](docs/README.md)\n",
			'docs/README.md' => "[internals](internals/README.md), [reports](internals/reports/)\n",
			'docs/internals/README.md' => "[topic](topic.md)\n",
			'docs/internals/topic.md' => "Back to [the index](README.md).\n",
			'docs/internals/orphan.md' => "Alone.\n",
			'docs/internals/reports/one.md' => "A report.\n",
		], ['index' => ['roots' => ['README.md'], 'docs' => ['docs/**']]]),
	);
});

$test('excludes: globally and per rule', static function () use ($scan, $same): void {
	$files = [
		'src/Sample.php' => "<?php declare(strict_types = 1);\n\n// On 2024-03-01.\n",
		'tests/Fixtures/Case.php' => "<?php declare(strict_types = 1);\n\n// On 2024-03-01.\nclass A {}\n",
		'tests/Unit/Fixtures/Deep/Case.php' => "<?php declare(strict_types = 1);\n\n// On 2024-03-01.\nclass A {}\n",
	];
	$same(
		['date src/Sample.php:3', 'date tests/Fixtures/Case.php:3', 'date tests/Unit/Fixtures/Deep/Case.php:3'],
		$scan($files, ['rules' => ['comment-above-declaration' => ['exclude' => ['tests/**/Fixtures/**']]], 'exclude' => []]),
	);
	$same(['date src/Sample.php:3'], $scan($files, ['exclude' => ['tests/**/Fixtures/**']]));
});

$violation = static fn (string $rule, string $text, int $line = 3): array => ['rule' => $rule, 'file' => 'src/Sample.php', 'line' => $line, 'text' => $text];
$entries = static function (array $violations): array {
	$entries = [];
	foreach ($violations as $violation) {
		$entries[$violation['key']] = ['key' => $violation['key'], 'rule' => $violation['rule'], 'file' => $violation['file']];
	}

	return $entries;
};

$test('the keys survive line moves and tell repeated text apart', static function () use ($violation, $same): void {
	$here = Text::keyed([$violation('date', '// On 2024-03-01.', 3), $violation('date', '// On 2024-03-01.', 9)]);
	$moved = Text::keyed([$violation('date', '//   On  2024-03-01.', 30), $violation('date', '// On 2024-03-01.', 90)]);
	$same(array_column($here, 'key'), array_column($moved, 'key'));
	$same(true, $here[0]['key'] !== $here[1]['key']);
});

$test('baseline: a new violation and a fixed one fail, the held ones pass', static function () use ($violation, $entries, $same): void {
	$held = Text::keyed([$violation('date', '// On 2024-03-01.'), $violation('history-word', '// As previously agreed.')]);
	$baseline = $entries($held);
	$same([], Text::check($held, $baseline, $baseline, 'baseline.json'));
	$grown = Text::keyed([$violation('date', '// On 2024-03-01.'), $violation('history-word', '// As previously agreed.'), $violation('date', '// On 2025-01-01.', 5)]);
	$failures = Text::check($grown, $baseline, $baseline, 'baseline.json');
	$same(1, count($failures));
	$same(0, strpos($failures[0], 'src/Sample.php:5: [date]'));
	$shrunk = Text::keyed([$violation('date', '// On 2024-03-01.')]);
	$failures = Text::check($shrunk, $baseline, $baseline, 'baseline.json');
	$same(1, count($failures));
	$same(true, strpos($failures[0], 'matches no violation any more: remove it') !== false);
});

$test('baseline: an entry the base lacks fails, a private name is never baselined', static function () use ($violation, $entries, $same): void {
	$held = Text::keyed([$violation('date', '// On 2024-03-01.')]);
	$grown = Text::keyed([$violation('date', '// On 2024-03-01.'), $violation('date', '// On 2025-01-01.', 5)]);
	$failures = Text::check($grown, $entries($grown), $entries($held), 'baseline.json');
	$same(1, count($failures));
	$same(true, strpos($failures[0], 'new against the base revision') !== false);
	$same([], Text::check($grown, $entries($grown), null, 'baseline.json'));

	$private = Text::keyed([$violation('private-name', '// From Zorblax.')]);
	$same(1, count(Text::check($private, $entries($private), null, 'baseline.json')));
	$written = Text::baseline(Text::writeBaseline(array_merge($held, $private)), 'baseline.json');
	$same(array_keys($entries($held)), array_keys($written));
});

$test('baseline: a file of another shape is refused', static function () use ($same): void {
	try {
		Text::baseline('{"violations": [{"key": "a", "rule": "unknown"}]}', 'baseline.json');
		throw new LogicException('No exception.');
	} catch (RuntimeException $e) {
		$same(true, strpos($e->getMessage(), 'unknown rule') !== false);
	}
});

printf("%d passed, %d failed.\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
