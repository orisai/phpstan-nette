<?php declare(strict_types = 1);

namespace OrisaiCoverage;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RuntimeException;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser;

final class Gaps
{

	public const BaselineClasses = ['missing-test', 'dead', 'unclassified'];

	public const JustifiedClasses = ['defensive', 'unreachable-in-tests', 'version-gated-uncovered'];

	public const CoveredOn = 'covered-on';

	/**
	 * @param array<int, true> $executed
	 * @return array{executable: int, covered: int, uncovered: list<int>, gaps: list<array{key: string, scope: string, file: string, start: int, end: int, lines: int}>}
	 */
	public static function forFile(string $root, string $file, array $executed): array
	{
		$path = $root . '/' . $file;
		$analyser = new ParsingFileAnalyser(true, false);
		$branches = $analyser->executableLinesIn($path);
		foreach ($analyser->ignoredLinesFor($path) as $line) {
			unset($branches[$line]);
		}

		$code = (string) file_get_contents($path);
		$codeLines = self::codeLines($code);
		[$scopes, $statements, $empty] = self::structure($code);
		foreach ($empty as [$start, $end]) {
			for ($line = $start; $line <= $end; $line++) {
				unset($branches[$line]);
			}
		}

		// A line is covered when its statement ran: a line of the statement outside the statements nested in it
		// executed, or for a function, any line of it. pcov and turbocov mark different lines of a statement spanning
		// several (the operands of a condition, the arguments of a call); the statement is what both agree on.
		usort($statements, static fn (array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));
		$innermost = [];
		foreach ($statements as $index => [$start, $end]) {
			for ($line = $start; $line <= $end; $line++) {
				$innermost[$line] = $index;
			}
		}

		$ran = [];
		foreach ($executed as $line => $true) {
			if (isset($innermost[$line])) {
				$ran[$innermost[$line]] = true;
			}
		}

		$executedLines = array_keys($executed);
		$functionRan = [];
		$isCovered = static function (int $line) use ($innermost, $statements, $ran, $executed, $executedLines, &$functionRan): bool {
			$index = $innermost[$line] ?? null;
			if ($index === null) {
				return isset($executed[$line]);
			}

			[$start, $end, $function] = $statements[$index];
			if (!$function) {
				return isset($ran[$index]);
			}

			if (!isset($functionRan[$index])) {
				$functionRan[$index] = false;
				foreach ($executedLines as $executedLine) {
					if ($executedLine >= $start && $executedLine <= $end) {
						$functionRan[$index] = true;
						break;
					}
				}
			}

			return $functionRan[$index];
		};

		ksort($branches);
		$blocks = [];
		$covered = 0;
		$uncovered = [];
		$current = null;
		foreach ($branches as $line => $branch) {
			$scope = self::scopeOf($scopes, $line);
			if ($isCovered($line)) {
				$covered++;
				$current = null;
				continue;
			}

			$uncovered[] = $line;

			if ($current !== null && $blocks[$current]['scope'] === $scope) {
				$blocks[$current]['end'] = $line;
				$blocks[$current]['lines']++;
				continue;
			}

			$blocks[] = ['scope' => $scope, 'start' => $line, 'end' => $line, 'lines' => 1];
			$current = count($blocks) - 1;
		}

		$gaps = [];
		$seen = [];
		foreach ($blocks as $block) {
			$snippet = [];
			for ($line = $block['start']; $line <= $block['end']; $line++) {
				$text = $codeLines[$line] ?? '';
				if ($text !== '') {
					$snippet[] = $text;
				}
			}

			$scope = $block['scope'] ?? $file;
			$key = $scope . '#' . substr(sha1($scope . "\n" . implode("\n", $snippet)), 0, 10);
			$seen[$key] = ($seen[$key] ?? 0) + 1;
			if ($seen[$key] > 1) {
				$key .= '~' . $seen[$key];
			}

			$gaps[] = [
				'key' => $key,
				'scope' => $scope,
				'file' => $file,
				'start' => $block['start'],
				'end' => $block['end'],
				'lines' => $block['lines'],
			];
		}

		return ['executable' => count($branches), 'covered' => $covered, 'uncovered' => $uncovered, 'gaps' => $gaps];
	}

	/**
	 * The code of each line with comments and whitespace normalised away, the text of a gap's key.
	 *
	 * @return array<int, string>
	 */
	private static function codeLines(string $code): array
	{
		$lines = [];
		$line = 1;
		foreach (token_get_all($code) as $token) {
			$text = is_array($token) ? $token[1] : $token;
			if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
				$text = str_repeat("\n", substr_count($text, "\n"));
			}

			foreach (explode("\n", $text) as $offset => $part) {
				$lines[$line + $offset] = ($lines[$line + $offset] ?? '') . $part;
			}

			$line += substr_count($text, "\n");
		}

		return array_map(static fn (string $text): string => trim((string) preg_replace('~\s+~', ' ', $text)), $lines);
	}

	/**
	 * @return list<array{string, int, int}>
	 */
	public static function scopes(string $code): array
	{
		return self::structure($code)[0];
	}

	/**
	 * @return array{list<array{string, int, int}>, list<array{int, int, bool}>, list<array{int, int}>}
	 */
	private static function structure(string $code): array
	{
		$parser = (new ParserFactory())->createForHostVersion();
		$nodes = $parser->parse($code);
		if ($nodes === null) {
			throw new RuntimeException('Unparsable code.');
		}

		$visitor = new class extends NodeVisitorAbstract {

			/** @var list<array{string, int, int}> */
			public array $scopes = [];

			/** @var list<array{int, int, bool}> */
			public array $statements = [];

			/** @var list<array{int, int}> */
			public array $empty = [];

			private string $namespace = '';

			/** @var list<string> */
			private array $classes = [];

			/** @var list<string> */
			private array $functions = [];

			public function enterNode(Node $node)
			{
				if ($node instanceof Stmt || $node instanceof Closure || $node instanceof ArrowFunction) {
					// A function, and a part of a statement that holds no code of its own (a case label, a catch, a
					// finally, an else), ran when any line of it did.
					$this->statements[] = [
						$node->getStartLine(),
						$node->getEndLine(),
						$node instanceof FunctionLike
						|| $node instanceof Case_
						|| $node instanceof Catch_
						|| $node instanceof Finally_
						|| $node instanceof Else_,
					];
				}

				// An empty body (a private constructor of a static class) runs nothing a test could cover.
				if ($node instanceof FunctionLike && !$node instanceof ArrowFunction && $node->getStmts() === []) {
					$this->empty[] = [$node->getStartLine(), $node->getEndLine()];
				}

				if ($node instanceof Namespace_) {
					$this->namespace = $node->name === null ? '' : $node->name->toString() . '\\';
				} elseif ($node instanceof ClassLike) {
					$this->classes[] = $node->name === null
						? 'class@anonymous'
						: $this->namespace . $node->name->toString();
				} elseif ($node instanceof ClassMethod || $node instanceof Function_) {
					$name = $node instanceof ClassMethod
						? $this->classes[count($this->classes) - 1] . '::' . $node->name->toString()
						: $this->namespace . $node->name->toString();
					if ($this->functions !== []) {
						$name = $this->functions[count($this->functions) - 1] . '/' . $name;
					}

					$this->functions[] = $name;
					$this->scopes[] = [$name, $node->getStartLine(), $node->getEndLine()];
				}

				return null;
			}

			public function leaveNode(Node $node)
			{
				if ($node instanceof ClassLike) {
					array_pop($this->classes);
				} elseif ($node instanceof ClassMethod || $node instanceof Function_) {
					array_pop($this->functions);
				}

				return null;
			}

		};
		$traverser = new NodeTraverser();
		$traverser->addVisitor($visitor);
		$traverser->traverse($nodes);

		return [$visitor->scopes, $visitor->statements, $visitor->empty];
	}

	/**
	 * @param list<array{string, int, int}> $scopes
	 */
	private static function scopeOf(array $scopes, int $line): ?string
	{
		$found = null;
		$size = PHP_INT_MAX;
		foreach ($scopes as [$name, $start, $end]) {
			if ($line >= $start && $line <= $end && $end - $start < $size) {
				$found = $name;
				$size = $end - $start;
			}
		}

		return $found;
	}

	/**
	 * @param list<string> $sourceFiles
	 * @param array<string, array<int, true>> $executed
	 * @return array{files: array<string, array{executable: int, covered: int, uncovered: list<int>}>, gaps: array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}>}
	 */
	public static function forFiles(string $root, array $sourceFiles, array $executed): array
	{
		$files = [];
		$gaps = [];
		foreach ($sourceFiles as $file) {
			$result = self::forFile($root, $file, $executed[$file] ?? []);
			$files[$file] = [
				'executable' => $result['executable'],
				'covered' => $result['covered'],
				'uncovered' => $result['uncovered'],
			];
			foreach ($result['gaps'] as $gap) {
				$gaps[$gap['key']] = $gap;
			}
		}

		return ['files' => $files, 'gaps' => $gaps];
	}

	/**
	 * @return list<string>
	 */
	public static function sourceFiles(string $root, string $source): array
	{
		$files = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
			$root . '/' . $source,
			\FilesystemIterator::SKIP_DOTS,
		));
		foreach ($iterator as $file) {
			if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
				$files[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * @param list<array{profile: string, executed: array<string, list<int>>}> $runs
	 * @return array<string, array<int, true>>
	 */
	public static function unite(array $runs, ?string $prefix = null): array
	{
		$executed = [];
		foreach ($runs as $run) {
			foreach ($run['executed'] as $path => $lines) {
				if ($prefix !== null) {
					if (strncmp($path, $prefix, strlen($prefix)) !== 0) {
						continue;
					}

					$path = substr($path, strlen($prefix));
				} elseif (strpos($path, ':') !== false) {
					continue;
				}

				foreach ($lines as $line) {
					$executed[$path][$line] = true;
				}
			}
		}

		return $executed;
	}

	/**
	 * Decides a run of the check.
	 *
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $gaps the gaps of the run
	 * @param array<string, array<string, mixed>> $entries the entries of the data file, by key
	 * @param array<string, array<string, mixed>>|null $baseEntries the entries of the data file on the base revision
	 * @param array{mode: string, primaryGaps?: array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}>, primaryFiles?: array<string, array{executable: int, covered: int}>, coveredElsewhere?: array<string, list<string>>} $context
	 *   mode full: every profile ran, primaryGaps are the gaps of the primary profile alone, coveredElsewhere the
	 *   profiles that execute a line of each of them; mode primary: only the primary profile ran
	 * @return array{failures: list<string>, counts: array<string, int>, lines: array<string, int>}
	 */
	public static function check(array $gaps, array $entries, ?array $baseEntries, array $context, string $dataFile): array
	{
		$failures = [];
		$counts = [];
		$lines = [];
		$matched = [];
		$fileEntries = [];
		foreach ($entries as $key => $entry) {
			if (strncmp($key, 'file:', 5) === 0) {
				$fileEntries[substr($key, 5)] = $key;
			}
		}

		$primary = $context['mode'] === 'primary';
		$entryOf = self::entriesOfGaps($gaps, $entries, $primary);
		foreach ($gaps as $key => $gap) {
			$entry = isset($entryOf[$key]) ? $entries[$entryOf[$key]] : null;
			if ($entry === null && $primary && isset($fileEntries[$gap['file']])) {
				$entry = $entries[$fileEntries[$gap['file']]];
				$matched[$fileEntries[$gap['file']]] = true;
			} elseif ($entry !== null) {
				$matched[$entryOf[$key]] = true;
			}

			$class = $entry === null ? null : (string) ($entry['class'] ?? '');
			$at = sprintf('%s:%d%s (%s)', $gap['file'], $gap['start'], $gap['end'] === $gap['start'] ? '' : '-' . $gap['end'], $key);
			if ($class === null) {
				$failures[] = sprintf(
					"Uncovered new code at %s, %d line(s): add a test that executes it, or delete it when it is dead.\n"
					. "  Only code a test cannot execute may be classified, in %s: {\"key\": %s, \"class\": \"defensive|unreachable-in-tests|version-gated-uncovered\", \"reason\": \"<why no test can execute it>\"}.\n"
					. '  missing-test and dead are not accepted for new code.',
					$at,
					$gap['lines'],
					$dataFile,
					json_encode($key, JSON_UNESCAPED_SLASHES),
				);
				continue;
			}

			if ($class === self::CoveredOn) {
				if (!$primary) {
					$failures[] = sprintf(
						'%s lists %s as covered on another profile, but no profile executes it: add a test or classify it.',
						$dataFile,
						$at,
					);
					continue;
				}
			} elseif (in_array($class, self::BaselineClasses, true)) {
				if ($baseEntries !== null && !in_array((string) ($baseEntries[$entryOf[$key]]['class'] ?? ''), self::BaselineClasses, true)) {
					$failures[] = sprintf(
						"%s classifies %s as %s, which only the baseline of the existing gaps may hold and the baseline only shrinks:\n"
						. '  add a test that executes it (missing-test) or delete it (dead), then remove the entry.',
						$dataFile,
						$at,
						$class,
					);
					continue;
				}
			} elseif (in_array($class, self::JustifiedClasses, true)) {
				if (trim((string) ($entry['reason'] ?? '')) === '') {
					$failures[] = sprintf('%s classifies %s as %s without a reason: give the reason.', $dataFile, $at, $class);
					continue;
				}
			} else {
				$failures[] = sprintf(
					'%s classifies %s with the unknown class "%s"; the classes are %s.',
					$dataFile,
					$at,
					$class,
					implode(', ', array_merge(self::JustifiedClasses, self::BaselineClasses, [self::CoveredOn])),
				);
				continue;
			}

			$counts[$class] = ($counts[$class] ?? 0) + 1;
			$lines[$class] = ($lines[$class] ?? 0) + $gap['lines'];
		}

		$coveredOn = $primary ? [] : self::coveredOnNeeds($gaps, $context['primaryGaps'] ?? [], $context['coveredElsewhere'] ?? []);
		$coveredOnLeft = array_map('count', $coveredOn);
		$uncoveredScopes = [];
		foreach ($gaps as $gap) {
			$uncoveredScopes[$gap['scope']] = true;
		}

		foreach ($entries as $key => $entry) {
			if (isset($matched[$key])) {
				continue;
			}

			$class = (string) ($entry['class'] ?? '');
			$where = isset($entry['at']) ? ' (' . $entry['at'] . ')' : '';
			// A gap some runs cover and others not (a race, an order); listed to be made deterministic.
			if (trim((string) ($entry['nondeterministic'] ?? '')) !== '') {
				continue;
			}

			if ($class === self::CoveredOn && !$primary) {
				$primaryGaps = $context['primaryGaps'] ?? [];
				if (strncmp($key, 'file:', 5) === 0) {
					$file = substr($key, 5);
					$primaryFile = $context['primaryFiles'][$file] ?? null;
					if ($primaryFile !== null && $primaryFile['executable'] > 0 && $primaryFile['covered'] === 0) {
						$counts[$class] = ($counts[$class] ?? 0) + 1;
						continue;
					}
				} elseif (($coveredOnLeft[explode('~', $key, 2)[0]] ?? 0) > 0) {
					$coveredOnLeft[explode('~', $key, 2)[0]]--;
					$counts[$class] = ($counts[$class] ?? 0) + 1;
					continue;
				}
			}

			if ($primary) {
				// The primary profile alone splits the gaps of code other profiles execute differently; an entry is
				// stale for sure only when its method has no uncovered line left.
				$scope = explode('#', $key, 2)[0];
				if ($class !== self::CoveredOn && isset($uncoveredScopes[$scope])) {
					continue;
				}

				if (strncmp($key, 'file:', 5) === 0) {
					$file = substr($key, 5);
					$primaryFile = $context['primaryFiles'][$file] ?? null;
					if ($primaryFile !== null && $primaryFile['executable'] > 0 && $primaryFile['covered'] === 0) {
						continue;
					}
				}
			}

			$failures[] = sprintf(
				'%s lists %s%s, which is no longer an uncovered gap (now covered, changed or removed): remove the entry%s.',
				$dataFile,
				$key,
				$where,
				in_array($class, self::BaselineClasses, true) ? '' : ', or move its classification to the gap the change left',
			);
		}

		$taken = array_fill_keys(array_merge(array_keys($gaps), array_keys($entries)), true);
		foreach ($coveredOn as $identical => $needed) {
			foreach (array_slice($needed, 0, $coveredOnLeft[$identical]) as [$gap, $profiles]) {
				if (isset($fileEntries[$gap['file']]) || (isset($entries[$gap['key']]) && !isset($matched[$gap['key']]))) {
					continue;
				}

				$file = $context['primaryFiles'][$gap['file']] ?? null;
				$whole = $file !== null && $file['covered'] === 0;
				$entryKey = $whole ? 'file:' . $gap['file'] : self::freeKey($identical, $taken);
				$taken[$entryKey] = true;
				$failures[] = sprintf(
					"%s:%d-%d (%s) is uncovered on the primary profile and covered on %s: add {\"key\": %s, \"class\": \"%s\", \"profiles\": [\"%s\"]} to %s, so the check of the primary profile alone accepts it.",
					$gap['file'],
					$gap['start'],
					$gap['end'],
					$gap['key'],
					implode(', ', $profiles),
					json_encode($entryKey, JSON_UNESCAPED_SLASHES),
					self::CoveredOn,
					implode('", "', $profiles),
					$dataFile,
				);
				if ($whole) {
					$fileEntries[$gap['file']] = $entryKey;
				}
			}
		}

		ksort($counts);

		return ['failures' => $failures, 'counts' => $counts, 'lines' => $lines];
	}

	/**
	 * The gaps of the primary profile that other profiles cover, per identical gaps of one method: as many as the
	 * primary profile has more of them than the merge, each with the profiles covering it.
	 *
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $gaps
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $primaryGaps
	 * @param array<string, list<string>> $coveredElsewhere
	 * @return array<string, list<array{array{key: string, scope: string, file: string, start: int, end: int, lines: int}, list<string>}>>
	 */
	public static function coveredOnNeeds(array $gaps, array $primaryGaps, array $coveredElsewhere): array
	{
		$merged = [];
		$positions = [];
		foreach ($gaps as $key => $gap) {
			$identical = explode('~', $key, 2)[0];
			$merged[$identical] = ($merged[$identical] ?? 0) + 1;
			$positions[$gap['file'] . ':' . $gap['start'] . '-' . $gap['end']] = true;
		}

		$needs = [];
		$sizes = [];
		foreach ($primaryGaps as $key => $gap) {
			$identical = explode('~', $key, 2)[0];
			$sizes[$identical] = ($sizes[$identical] ?? 0) + 1;
			$profiles = $coveredElsewhere[$key] ?? [];
			if ($profiles !== [] && !isset($positions[$gap['file'] . ':' . $gap['start'] . '-' . $gap['end']])) {
				$needs[$identical][] = [$gap, $profiles];
			}
		}

		foreach ($needs as $identical => $needed) {
			$needs[$identical] = array_slice($needed, 0, max(0, $sizes[$identical] - ($merged[$identical] ?? 0)));
		}

		return array_filter($needs);
	}

	/**
	 * @param array<string, true> $taken
	 */
	public static function freeKey(string $identical, array $taken): string
	{
		for ($n = 1; ; $n++) {
			$key = $n === 1 ? $identical : $identical . '~' . $n;
			if (!isset($taken[$key])) {
				return $key;
			}
		}
	}

	/**
	 * The entry of each gap: its own key, else an entry of an identical gap of the same method no gap holds.
	 *
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $gaps
	 * @param array<string, array<string, mixed>> $entries
	 * @param bool $coveredOn whether a covered-on entry may be taken
	 * @return array<string, string>
	 */
	private static function entriesOfGaps(array $gaps, array $entries, bool $coveredOn): array
	{
		$entryOf = [];
		$spare = [];
		foreach ($gaps as $key => $gap) {
			if (isset($entries[$key])) {
				$entryOf[$key] = $key;
			}
		}

		foreach ($entries as $key => $entry) {
			if (!isset($gaps[$key]) && ($coveredOn || ($entry['class'] ?? '') !== self::CoveredOn)) {
				$spare[explode('~', $key, 2)[0]][] = $key;
			}
		}

		foreach ($gaps as $key => $gap) {
			$identical = explode('~', $key, 2)[0];
			if (!isset($entryOf[$key]) && ($spare[$identical] ?? []) !== []) {
				$entryOf[$key] = array_shift($spare[$identical]);
			}
		}

		return $entryOf;
	}

}
