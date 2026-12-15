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

$check = static fn (array $gaps, array $entries, ?array $base = null, array $unexplained = []): array => Gaps::check(
	$gaps,
	$entries,
	$base,
	$unexplained,
	'tools/coverage/gaps.json',
);
$messages = static fn (array $result): array => array_column($result['failures'], 'message');
$entry = static fn (string $key, string $class, string $reason = 'r'): array => [$key => ['key' => $key, 'class' => $class, 'reason' => $reason]];
[$coveredKey, $uncoveredKey] = array_keys($fixture['gaps']);

$test('a new gap fails, naming the place, the method and what to do', static function () use ($fixture, $check, $messages, $same, $contains, $entry, $coveredKey): void {
	$result = $check($fixture['gaps'], $entry($coveredKey, 'missing-test'));
	$same(1, count($result['failures']));
	$same(['src/Sample.php', 'Fixture\Sample::uncovered'], [$result['failures'][0]['file'], $result['failures'][0]['scope']]);
	$contains('Uncovered new code at src/Sample.php:22-25', $messages($result)[0]);
	$contains('add a test that executes it', $messages($result)[0]);
	$contains('// @codeCoverageIgnore <reason>', $messages($result)[0]);
});

$test('the backlog passes while the base holds it, fails on an entry the base lacks', static function () use ($fixture, $check, $messages, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'unclassified');
	$same([], $check($fixture['gaps'], $entries)['failures']);
	$same([], $check($fixture['gaps'], $entries, $entries)['failures']);
	$same(['missing-test' => 1, 'unclassified' => 1], $check($fixture['gaps'], $entries, $entries)['counts']);
	$same(['missing-test' => 3, 'unclassified' => 3], $check($fixture['gaps'], $entries, $entries)['lines']);
	$result = $check($fixture['gaps'], $entries, $entry($coveredKey, 'missing-test'));
	$same(1, count($result['failures']));
	$contains('the backlog only shrinks', $messages($result)[0]);
});

$test('a class outside the backlog fails', static function () use ($fixture, $check, $messages, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$result = $check($fixture['gaps'], $entry($coveredKey, 'defensive') + $entry($uncoveredKey, 'missing-test'));
	$same(1, count($result['failures']));
	$contains('unknown class "defensive"', $messages($result)[0]);
});

$test('identical gaps of one method take each other\'s entries, numbered in any order', static function () use ($fixture, $check, $same, $entry, $uncoveredKey): void {
	$gap = $fixture['gaps'][$uncoveredKey];
	$gaps = [$uncoveredKey => $gap, $uncoveredKey . '~2' => ['key' => $uncoveredKey . '~2'] + $gap];
	$entries = $entry($uncoveredKey . '~2', 'missing-test') + $entry($uncoveredKey . '~3', 'missing-test');
	$same([], $check($gaps, $entries, $entries)['failures']);
	$same(['missing-test' => 2], $check($gaps, $entries, $entries)['counts']);
	$same(1, count($check($gaps, $entry($uncoveredKey . '~3', 'missing-test'), $entries)['failures']));
});

$test('an entry matching no gap is stale', static function () use ($fixture, $check, $messages, $same, $contains, $entry, $coveredKey, $uncoveredKey): void {
	$entries = $entry($coveredKey, 'missing-test') + $entry($uncoveredKey, 'missing-test');
	$gaps = $fixture['gaps'];
	unset($gaps[$coveredKey]);
	$result = $check($gaps, $entries, $entries);
	$same(1, count($result['failures']));
	$contains('no longer an uncovered gap', $messages($result)[0]);
});

$test('code marked untestable is no executable line; a mark without a reason fails', static function () use ($fixtures, $check, $messages, $same, $contains): void {
	$result = Gaps::forFiles($fixtures, ['src/Ignored.php'], []);
	$file = $result['files']['src/Ignored.php'];
	// Line 11 trails the code, 21-22 lie between the start and the end, 34 is in the method of the doc comment.
	$same([10, 14, 19, 26], $file['lines']);
	$same([39], $file['unexplained']);
	$same(
		['Fixture\Ignored::line 10-14', 'Fixture\Ignored::block 19-26'],
		array_values(array_map(static fn (array $gap): string => $gap['scope'] . ' ' . $gap['start'] . '-' . $gap['end'], $result['gaps'])),
	);
	$failures = $messages($check([], [], null, ['src/Ignored.php' => $file['unexplained']]));
	$same(1, count($failures));
	$contains('src/Ignored.php:39 marks code untestable without a reason', $failures[0]);
});

$test('two blocks in one file ignore only their own lines', static function () use ($fixtures, $same): void {
	$result = Gaps::forFiles($fixtures, ['src/TwoBlocks.php'], []);
	$same([16, 21, 32], $result['files']['src/TwoBlocks.php']['lines']);
});

$test('the clover report counts the lines the check counts', static function () use ($fixtures, $scratch, $same): void {
	$executed = ['src/Ignored.php' => [10 => true, 14 => true]];
	$files = Gaps::forFiles($fixtures, ['src/Ignored.php'], $executed)['files'];
	Gaps::writeReports($fixtures, $files, $scratch . '/clover.xml', null);
	$xml = simplexml_load_file($scratch . '/clover.xml');
	$lines = [];
	foreach ($xml->xpath('//line[@type="stmt"]') as $line) {
		$lines[(int) $line['num']] = (int) $line['count'] > 0;
	}

	ksort($lines);
	$same([10 => true, 14 => true, 19 => false, 26 => false], $lines);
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

$shrinks = static fn (array $entries, array $base): array => Gaps::shrinks($entries, $base, 'tools/coverage/gaps.json');

$test('a backlog that shrinks or stays passes the shrink check', static function () use ($shrinks, $same, $entry): void {
	$base = $entry('A::a#1', 'missing-test') + $entry('A::b#2', 'unclassified');
	$same([], $shrinks($base, $base));
	$same([], $shrinks($entry('A::a#1', 'missing-test'), $base));
	$same([], $shrinks($entry('A::b#2', 'missing-test'), $base));
});

$test('an entry dead on the base passes the shrink check as missing-test, not as dead', static function () use ($shrinks, $same, $contains, $entry): void {
	$base = $entry('A::c#3', 'dead');
	$same([], $shrinks($entry('A::c#3', 'missing-test'), $base));
	$same([], $shrinks([], $base));
	$contains('unknown class "dead"', $shrinks($entry('A::c#3', 'dead'), $base)[0]);
});

$test('an entry the base lacks fails the shrink check, named', static function () use ($shrinks, $same, $contains, $entry): void {
	$failures = $shrinks($entry('A::a#1', 'missing-test') + $entry('A::new#9', 'missing-test'), $entry('A::a#1', 'missing-test'));
	$same(1, count($failures));
	$contains("lists A::new#9, which the base revision's backlog does not hold", $failures[0]);
});

$test('a class saying less of its gap than on the base fails the shrink check', static function () use ($shrinks, $same, $contains, $entry): void {
	$failures = $shrinks($entry('A::a#1', 'unclassified'), $entry('A::a#1', 'dead'));
	$same(1, count($failures));
	$contains('classifies A::a#1 as unclassified, the base revision as dead', $failures[0]);
	$contains('unknown class "defensive"', $shrinks($entry('A::a#1', 'defensive'), $entry('A::a#1', 'dead'))[0]);
});

$test('a malformed data file fails', static function () use ($same): void {
	foreach (['', '[]', '{"gaps": {"a": {}}}', '{"gaps": [{"key": "A::a#1"}]}', '{"gaps": [{"key": "A::a#1", "class": "missing-test"}, {"key": "A::a#1", "class": "missing-test"}]}'] as $json) {
		try {
			Gaps::backlog($json, 'gaps.json');
			$failure = null;
		} catch (RuntimeException $e) {
			$failure = $e->getMessage();
		}

		$same(true, is_string($failure) && strpos($failure, 'gaps.json') !== false, $json);
	}

	$same(['A::a#1'], array_keys(Gaps::backlog('{"gaps": [{"key": "A::a#1", "class": "missing-test"}]}', 'gaps.json')));
});

printf("%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
