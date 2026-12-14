#!/usr/bin/env php
<?php declare(strict_types = 1);

// Usage: php tools/coverage/tests/run.php <vendor dir>

use OrisaiCoverage\Gaps;

$root = dirname(__DIR__, 3);
require $root . '/' . ($argv[1] ?? 'vendor') . '/autoload.php';
require dirname(__DIR__) . '/Gaps.php';

$fixtures = __DIR__ . '/fixtures';
$tempDirectory = json_decode((string) file_get_contents(dirname(__DIR__) . '/config.json'), true)['tempDirectory'];
$scratch = $tempDirectory::path('coverage-tool');
mkdir($scratch, 0777, true);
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
$contains = static function (string $needle, string $haystack): void {
	if (strpos($haystack, $needle) === false) {
		throw new RuntimeException(sprintf("'%s' not in:\n%s", $needle, $haystack));
	}
};

// Lines 10 and 11 of Sample::covered() and the body of helper() run.
$executed = ['src/Sample.php' => [10 => true, 11 => true, 32 => true]];
$gapsOf = static fn (string $dir, array $executed): array => Gaps::forFiles($dir, ['src/Sample.php'], $executed);
$keyed = static function (array $gaps): array {
	$result = [];
	foreach ($gaps as $gap) {
		$result[] = $gap['scope'] . ' ' . $gap['start'] . '-' . $gap['end'] . ' ' . $gap['lines'];
	}

	return $result;
};
$fixture = $gapsOf($fixtures, $executed);

$test('gaps per method, a covered line splitting none, a whole uncovered method one gap', static function () use ($fixture, $keyed, $same): void {
	$same(
		['Fixture\Sample::covered 14-17 3', 'Fixture\Sample::uncovered 22-25 3'],
		$keyed($fixture['gaps']),
	);
	$same(['executable' => 9, 'covered' => 3], array_slice($fixture['files']['src/Sample.php'], 0, 2));
});

$test('the keys are of the code: comments added, changed or moved keep them', static function () use ($fixtures, $scratch, $executed, $fixture, $gapsOf, $same): void {
	$code = (string) file_get_contents($fixtures . '/src/Sample.php');
	@mkdir($scratch . '/src');
	file_put_contents($scratch . '/src/Sample.php', strtr($code, [
		"\t\t\$text .= 'b';" => "\t\t/** @var string \$text */ \$text .= 'b'; // appended",
		"\t\t\$value *= 2;" => "\t\t\$value *= /* twice */ 2;",
	]));
	$moved = $gapsOf($scratch, $executed);
	$same(array_column($fixture['gaps'], 'key'), array_column($moved['gaps'], 'key'));
});

$test('the keys survive lines added above, a changed line changes its key only', static function () use ($fixtures, $scratch, $executed, $fixture, $gapsOf, $same): void {
	$code = (string) file_get_contents($fixtures . '/src/Sample.php');
	@mkdir($scratch . '/src');
	file_put_contents($scratch . '/src/Sample.php', str_replace("final class", "// one\n// two\nfinal class", $code));
	$shifted = [];
	foreach ($executed['src/Sample.php'] as $line => $true) {
		$shifted[$line + 2] = true;
	}

	$moved = $gapsOf($scratch, ['src/Sample.php' => $shifted]);
	$same(array_keys($fixture['gaps']), array_keys($moved['gaps']), 'shifted');

	file_put_contents($scratch . '/src/Sample.php', str_replace("\$text .= 'b';", "\$text .= 'c';", $code));
	$changed = $gapsOf($scratch, $executed);
	$keys = array_keys($fixture['gaps']);
	$changedKeys = array_keys($changed['gaps']);
	$same($keys[0], $changedKeys[0], 'untouched gap');
	$same(true, $keys[1] !== $changedKeys[1], 'changed gap');
});

$check = static fn (array $gaps, array $entries, ?array $base = null, array $context = ['mode' => 'primary', 'primaryFiles' => []]): array => Gaps::check(
	$gaps,
	$entries,
	$base,
	$context,
	'tools/coverage/gaps.json',
);
$entry = static fn (string $key, string $class, string $reason = 'r'): array => [$key => ['key' => $key, 'class' => $class, 'reason' => $reason]];
[$coveredKey, $uncoveredKey] = array_keys($fixture['gaps']);

$test('an unclassified new gap fails, naming the place and what to do', static function () use ($fixture, $check, $same, $contains, $entry, $coveredKey): void {
	$result = $check($fixture['gaps'], $entry($coveredKey, 'defensive'));
	$same(1, count($result['failures']));
	$contains('Uncovered new code at src/Sample.php:22-25', $result['failures'][0]);
	$contains('add a test that executes it', $result['failures'][0]);
	$contains('missing-test and dead are not accepted', $result['failures'][0]);
});

$test('justified classes pass with a reason, fail without one', static function () use ($fixture, $check, $same, $entry, $coveredKey, $uncoveredKey): void {
	$result = $check($fixture['gaps'], $entry($coveredKey, 'defensive') + $entry($uncoveredKey, 'unreachable-in-tests'));
	$same([], $result['failures']);
	$same(['defensive' => 1, 'unreachable-in-tests' => 1], $result['counts']);
	$result = $check($fixture['gaps'], $entry($coveredKey, 'defensive', ' ') + $entry($uncoveredKey, 'version-gated-uncovered'));
	$same(1, count($result['failures']));
});

$test('missing-test and dead pass only while the base holds them in the baseline', static function () use ($fixture, $check, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'dead');
	$same([], $check($fixture['gaps'], $entries, $entries)['failures']);
	$same([], $check($fixture['gaps'], $entries, $entry($coveredKey, 'unclassified') + $entry($uncoveredKey, 'missing-test'))['failures']);
	$result = $check($fixture['gaps'], $entries, $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'defensive'));
	$same(1, count($result['failures']));
	$contains('the baseline only shrinks', $result['failures'][0]);
	$same(2, count($check($fixture['gaps'], $entries, [])['failures']));
});

$test('identical gaps of one method take each other\'s entries, numbered in any order', static function () use ($fixture, $check, $same, $entry, $uncoveredKey): void {
	$gap = $fixture['gaps'][$uncoveredKey];
	$gaps = [$uncoveredKey => $gap, $uncoveredKey . '~2' => ['key' => $uncoveredKey . '~2'] + $gap];
	$entries = $entry($uncoveredKey . '~2', 'missing-test') + $entry($uncoveredKey . '~3', 'missing-test');
	$same([], $check($gaps, $entries, $entries)['failures']);
	$same(['missing-test' => 2], $check($gaps, $entries, $entries)['counts']);
	$same(1, count($check($gaps, $entry($uncoveredKey . '~3', 'missing-test'), $entries)['failures']));
});

$test('a covered-on gap among identical gaps of one method takes a key the merge leaves free', static function () use ($fixture, $check, $same, $contains, $entry, $uncoveredKey): void {
	$gap = $fixture['gaps'][$uncoveredKey];
	$at = static fn (string $key, int $line): array => [$key => ['key' => $key, 'start' => $line, 'end' => $line] + $gap];
	$primaryGaps = $at($uncoveredKey, 10) + $at($uncoveredKey . '~2', 20) + $at($uncoveredKey . '~3', 30);
	$merged = $at($uncoveredKey, 20) + $at($uncoveredKey . '~2', 30);
	$context = ['mode' => 'full', 'primaryGaps' => $primaryGaps, 'primaryFiles' => ['src/Sample.php' => ['executable' => 9, 'covered' => 3]], 'coveredElsewhere' => [$uncoveredKey => ['php74']]];
	$entries = $entry($uncoveredKey, 'missing-test') + $entry($uncoveredKey . '~2', 'missing-test');
	$result = $check($merged, $entries, $entries, $context);
	$same(1, count($result['failures']));
	$contains('"key": "' . addslashes($uncoveredKey) . '~3", "class": "covered-on"', $result['failures'][0]);
	$entries += [$uncoveredKey . '~3' => ['key' => $uncoveredKey . '~3', 'class' => 'covered-on', 'profiles' => ['php74']]];
	$same([], $check($merged, $entries, $entries, $context)['failures']);
	$same([], $check($primaryGaps, $entries, $entries)['failures']);
});

$test('an entry matching no gap is stale', static function () use ($fixture, $check, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'defensive');
	$gaps = $fixture['gaps'];
	unset($gaps[$coveredKey]);
	$result = $check($gaps, $entries, $entries, ['mode' => 'full']);
	$same(1, count($result['failures']));
	$contains('no longer an uncovered gap', $result['failures'][0]);
	// The primary profile alone cannot tell while the method keeps an uncovered line.
	$unknown = $entries + $entry('Fixture\Sample::uncovered#0123456789', 'missing-test');
	$same(1, count($check($fixture['gaps'], $unknown, $unknown, ['mode' => 'full'])['failures']));
	$same([], $check($fixture['gaps'], $unknown, $unknown)['failures']);
});

$test('a nondeterministic entry is not stale when its gap is covered', static function () use ($fixture, $check, $same, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'defensive');
	$entries[$coveredKey]['nondeterministic'] = 'a race of parallel writers';
	$gaps = $fixture['gaps'];
	unset($gaps[$coveredKey]);
	$same([], $check($gaps, $entries, $entries, ['mode' => 'full'])['failures']);
	$same([], $check($fixture['gaps'], $entries, $entries, ['mode' => 'full'])['failures']);
});

$test('an unknown class fails', static function () use ($fixture, $check, $same, $entry, $coveredKey, $uncoveredKey): void {
	$result = $check($fixture['gaps'], $entry($coveredKey, 'testable') + $entry($uncoveredKey, 'defensive'));
	$same(1, count($result['failures']));
});

$test('covered-on: accepted by the primary profile alone, verified by the full run', static function () use ($fixture, $check, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'covered-on') + $entry($uncoveredKey, 'defensive');
	$same([], $check($fixture['gaps'], $entries)['failures']);
	$merged = $fixture['gaps'];
	unset($merged[$coveredKey]);
	$full = [
		'mode' => 'full',
		'primaryGaps' => $fixture['gaps'],
		'primaryFiles' => $fixture['files'],
		'coveredElsewhere' => [$coveredKey => ['latte2']],
	];
	$same([], $check($merged, $entries, null, $full)['failures']);
	$result = $check($fixture['gaps'], $entries, null, $full);
	$same(1, count($result['failures']));
	$contains('no profile executes it', $result['failures'][0]);
	$result = $check($merged, $entry($uncoveredKey, 'defensive'), null, $full);
	$same(1, count($result['failures']));
	$contains('"class": "covered-on", "profiles": ["latte2"]', $result['failures'][0]);
});

$test('a file entry of covered-on stands for every gap of a file the primary profile never loads', static function () use ($fixtures, $gapsOf, $check, $same): void {
	$none = $gapsOf($fixtures, []);
	$entries = ['file:src/Sample.php' => ['key' => 'file:src/Sample.php', 'class' => 'covered-on', 'profiles' => ['php74']]];
	$same([], $check($none['gaps'], $entries, null, ['mode' => 'primary', 'primaryFiles' => $none['files']])['failures']);
	$full = ['mode' => 'full', 'primaryGaps' => $none['gaps'], 'primaryFiles' => $none['files'], 'coveredElsewhere' => []];
	$same([], $check([], $entries, null, $full)['failures']);
});

$test('the scopes name methods with their class, functions with their namespace, closures by their method', static function () use ($same): void {
	$scopes = Gaps::scopes("<?php\nnamespace A;\nclass B {\n function c() {\n return function () {\n return 1;\n };\n }\n}\nfunction d() {}\n");
	$same([['A\B::c', 4, 8], ['A\d', 10, 10]], $scopes);
});

$test('a statement spanning lines is covered by any of its lines, a function and a case by any line of them', static function () use ($fixtures, $same): void {
	// pcov marks the operand lines 11 and 12 of the condition, turbocov only line 10; neither marks the signature.
	// The label method runs its first case: line 22 and 24 executed, never the label line 23.
	foreach ([[10 => true, 17 => true, 22 => true, 24 => true], [10 => true, 11 => true, 12 => true, 17 => true, 22 => true, 24 => true]] as $executed) {
		$result = Gaps::forFiles($fixtures, ['src/Statements.php'], ['src/Statements.php' => $executed]);
		$same(['Fixture\Statements::condition#', 'Fixture\Statements::label#'], array_map(static fn (array $gap): string => explode('#', $gap['key'])[0] . '#', array_values($result['gaps'])));
		$same([14, 26], $result['files']['src/Statements.php']['uncovered']);
	}
});

printf("%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
