<?php declare(strict_types = 1);

namespace OrisaiCoverage;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RuntimeException;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlFacade;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser;

final class Gaps
{

	public const BaselineClasses = ['missing-test', 'unclassified'];

	/**
	 * How much a class says of its gap: an entry may change only to a class that says as much or more. A base revision
	 * may still hold the retired class dead.
	 */
	private const ClassWeight = ['unclassified' => 0, 'missing-test' => 1, 'dead' => 1];

	/**
	 * @param array<int, true> $executed
	 * @return array{executable: int, covered: int, lines: list<int>, uncovered: list<int>, unexplained: list<int>, gaps: list<array{key: string, scope: string, file: string, start: int, end: int, lines: int}>}
	 */
	public static function forFile(string $root, string $file, array $executed): array
	{
		$path = $root . '/' . $file;
		$code = (string) file_get_contents($path);
		// The analyser's own reading of the marks is off: it takes the line forms only without a reason, and a
		// `// @codeCoverageIgnoreEnd` after an unrecognised Start makes it ignore everything up to the next End.
		$analyser = new ParsingFileAnalyser(false, false);
		$branches = $analyser->executableLinesIn($path);
		[$ignored, $unexplained] = self::ignored($code);
		foreach ([...$analyser->ignoredLinesFor($path), ...$ignored] as $line) {
			unset($branches[$line]);
		}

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

		return [
			'executable' => count($branches),
			'covered' => $covered,
			'lines' => array_keys($branches),
			'uncovered' => $uncovered,
			'unexplained' => $unexplained,
			'gaps' => $gaps,
		];
	}

	/**
	 * The lines the annotations of untestable code mark: `// @codeCoverageIgnore <reason>` after the code of a line,
	 * `// @codeCoverageIgnoreStart <reason>` to `// @codeCoverageIgnoreEnd`, and `@codeCoverageIgnore <reason>` in the
	 * doc comment of a function, method, class or trait, which ignores all of it as php-code-coverage does.
	 *
	 * @return array{list<int>, list<int>} the lines marked, the lines of annotations without a reason
	 */
	public static function ignored(string $code): array
	{
		$ignored = [];
		$unexplained = [];
		$start = null;
		foreach (token_get_all($code) as $token) {
			if (!is_array($token) || ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT)) {
				continue;
			}

			if ($token[0] === T_DOC_COMMENT) {
				if (preg_match('~@codeCoverageIgnore\b(.*)$~m', $token[1], $match) === 1 && trim(rtrim(trim($match[1]), '*/')) === '') {
					$unexplained[] = $token[2] + substr_count(substr($token[1], 0, (int) strpos($token[1], '@codeCoverageIgnore')), "\n");
				}

				continue;
			}

			if (preg_match('~^//\s*@codeCoverageIgnore(Start|End)?\b(.*)$~', trim($token[1]), $match) !== 1) {
				continue;
			}

			$line = $token[2];
			if ($match[1] !== 'End' && trim($match[2]) === '') {
				$unexplained[] = $line;
			}

			if ($match[1] === '') {
				$ignored[] = $line;
			} elseif ($match[1] === 'Start') {
				$start = $line;
			} else {
				foreach (range($start ?? $line, $line) as $ignoredLine) {
					$ignored[] = $ignoredLine;
				}

				$start = null;
			}
		}

		$parser = (new ParserFactory())->createForHostVersion();
		$nodes = $parser->parse($code);
		if ($nodes === null) {
			throw new RuntimeException('Unparsable code.');
		}

		$declarations = (new NodeFinder())->find($nodes, static fn (Node $node): bool => ($node instanceof Class_ && !$node->isAnonymous())
			|| $node instanceof Trait_
			|| $node instanceof ClassMethod
			|| $node instanceof Function_);
		foreach ($declarations as $declaration) {
			$doc = $declaration->getDocComment();
			if ($doc !== null && strpos($doc->getText(), '@codeCoverageIgnore') !== false) {
				foreach (range($declaration->getStartLine(), $declaration->getEndLine()) as $ignoredLine) {
					$ignored[] = $ignoredLine;
				}
			}
		}

		return [$ignored, $unexplained];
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
	 * @return array{files: array<string, array{executable: int, covered: int, lines: list<int>, uncovered: list<int>, unexplained: list<int>}>, gaps: array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}>}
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
				'lines' => $result['lines'],
				'uncovered' => $result['uncovered'],
				'unexplained' => $result['unexplained'],
			];
			foreach ($result['gaps'] as $gap) {
				$gaps[$gap['key']] = $gap;
			}
		}

		return ['files' => $files, 'gaps' => $gaps];
	}

	/**
	 * Writes the coverage of the files as php-code-coverage reports, with the lines the check counts: the executable
	 * lines without the ones marked untestable.
	 *
	 * @param array<string, array{lines: list<int>, uncovered: list<int>}> $files
	 */
	public static function writeReports(string $root, array $files, ?string $clover, ?string $html): void
	{
		$filter = new Filter();
		$raw = [];
		foreach ($files as $file => $counts) {
			$filter->includeFile($root . '/' . $file);
			$uncovered = array_flip($counts['uncovered']);
			foreach ($counts['lines'] as $line) {
				$raw[$root . '/' . $file][$line] = isset($uncovered[$line]) ? -1 : 1;
			}
		}

		$driver = new class extends Driver {

			public function nameAndVersion(): string
			{
				return 'tools/coverage';
			}

			public function start(): void
			{
			}

			public function stop(): RawCodeCoverageData
			{
				return RawCodeCoverageData::fromXdebugWithoutPathCoverage([]);
			}

		};
		$coverage = new CodeCoverage($driver, $filter);
		$coverage->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($raw), 'tests');
		if ($clover !== null) {
			(new Clover())->process($coverage, $clover);
		}

		if ($html !== null) {
			(new HtmlFacade())->process($coverage, $html);
		}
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
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $gaps the gaps of the merged run
	 * @param array<string, array<string, mixed>> $entries the entries of the data file, by key
	 * @param array<string, array<string, mixed>>|null $baseEntries the entries of the data file on the base revision
	 * @param array<string, list<int>> $unexplained the lines of annotations without a reason, by file
	 * @return array{failures: list<array{file: string|null, scope: string|null, message: string}>, counts: array<string, int>, lines: array<string, int>}
	 */
	public static function check(array $gaps, array $entries, ?array $baseEntries, array $unexplained, string $dataFile): array
	{
		$failures = [];
		$counts = [];
		$lines = [];
		$matched = [];
		$entryOf = self::entriesOfGaps($gaps, $entries);
		foreach ($gaps as $key => $gap) {
			$entry = isset($entryOf[$key]) ? $entries[$entryOf[$key]] : null;
			$at = sprintf('%s:%d%s (%s)', $gap['file'], $gap['start'], $gap['end'] === $gap['start'] ? '' : '-' . $gap['end'], $key);
			$failure = ['file' => $gap['file'], 'scope' => $gap['scope']];
			if ($entry === null) {
				$failures[] = $failure + ['message' => sprintf(
					"Uncovered new code at %s, %d line(s): add a test that executes it, or delete it when it is dead.\n"
					. '  Only code a test cannot execute may be marked untestable, at the code: `// @codeCoverageIgnore <reason>`'
					. ' after its line, `// @codeCoverageIgnoreStart <reason>` … `// @codeCoverageIgnoreEnd`, or'
					. ' `@codeCoverageIgnore <reason>` in the doc comment of its method.',
					$at,
					$gap['lines'],
				)];
				continue;
			}

			$matched[$entryOf[$key]] = true;
			$class = (string) ($entry['class'] ?? '');
			if (!in_array($class, self::BaselineClasses, true)) {
				$failures[] = $failure + ['message' => sprintf(
					'%s classifies %s with the unknown class "%s"; the classes are %s.',
					$dataFile,
					$at,
					$class,
					implode(', ', self::BaselineClasses),
				)];
				continue;
			}

			$grown = $baseEntries === null ? null : self::grown($entryOf[$key], $class, $baseEntries, $dataFile, $at);
			if ($grown !== null) {
				$failures[] = $failure + ['message' => $grown];
				continue;
			}

			$counts[$class] = ($counts[$class] ?? 0) + 1;
			$lines[$class] = ($lines[$class] ?? 0) + $gap['lines'];
		}

		foreach ($entries as $key => $entry) {
			if (isset($matched[$key])) {
				continue;
			}

			$failures[] = ['file' => isset($entry['at']) ? explode(':', (string) $entry['at'])[0] : null, 'scope' => explode('#', $key, 2)[0], 'message' => sprintf(
				'%s lists %s%s, which is no longer an uncovered gap (now covered, changed or removed): remove the entry.',
				$dataFile,
				$key,
				isset($entry['at']) ? ' (' . $entry['at'] . ')' : '',
			)];
		}

		foreach ($unexplained as $file => $fileLines) {
			foreach ($fileLines as $line) {
				$failures[] = ['file' => $file, 'scope' => null, 'message' => sprintf(
					'%s:%d marks code untestable without a reason: say in a few words, on the same comment, why no test can execute it.',
					$file,
					$line,
				)];
			}
		}

		ksort($counts);

		return ['failures' => $failures, 'counts' => $counts, 'lines' => $lines];
	}

	/**
	 * The entries of the data file that make the backlog grow against the base revision's.
	 *
	 * @param array<string, array<string, mixed>> $entries the entries of the data file, by key
	 * @param array<string, array<string, mixed>> $baseEntries the entries of the data file on the base revision
	 * @return list<string> a message per entry
	 */
	public static function shrinks(array $entries, array $baseEntries, string $dataFile): array
	{
		$failures = [];
		foreach ($entries as $key => $entry) {
			$class = (string) ($entry['class'] ?? '');
			$at = $key . (isset($entry['at']) ? ' (' . $entry['at'] . ')' : '');
			$failure = in_array($class, self::BaselineClasses, true)
				? self::grown($key, $class, $baseEntries, $dataFile, $at)
				: sprintf('%s classifies %s with the unknown class "%s"; the classes are %s.', $dataFile, $at, $class, implode(', ', self::BaselineClasses));
			if ($failure !== null) {
				$failures[] = $failure;
			}
		}

		return $failures;
	}

	/**
	 * The entries of a data file, by key.
	 *
	 * @return array<string, array<string, mixed>>
	 * @throws RuntimeException when the file is no list of entries with a key each, every key once
	 */
	public static function backlog(string $json, string $file): array
	{
		$data = json_decode($json, true);
		if (!is_array($data) || !isset($data['gaps']) || !is_array($data['gaps']) || array_values($data['gaps']) !== $data['gaps']) {
			throw new RuntimeException(sprintf('%s is no object with the list "gaps".', $file));
		}

		$entries = [];
		foreach ($data['gaps'] as $index => $entry) {
			if (!is_array($entry) || !is_string($entry['key'] ?? null) || !is_string($entry['class'] ?? null)) {
				throw new RuntimeException(sprintf('Entry %d of %s has no string "key" and "class".', $index, $file));
			}

			if (isset($entries[$entry['key']])) {
				throw new RuntimeException(sprintf('%s lists %s twice.', $file, $entry['key']));
			}

			$entries[$entry['key']] = $entry;
		}

		return $entries;
	}

	/**
	 * Why an entry makes the backlog grow against the base revision's, null when it does not.
	 *
	 * @param array<string, array<string, mixed>> $baseEntries
	 */
	private static function grown(string $key, string $class, array $baseEntries, string $dataFile, string $at): ?string
	{
		$baseClass = (string) ($baseEntries[$key]['class'] ?? '');
		if (!isset(self::ClassWeight[$baseClass])) {
			return sprintf(
				"%s lists %s, which the base revision's backlog does not hold; the backlog only shrinks:\n"
				. '  add a test that executes it, delete it when it is dead, or mark it untestable at the code, then remove the entry.',
				$dataFile,
				$at,
			);
		}

		if (self::ClassWeight[$class] < self::ClassWeight[$baseClass]) {
			return sprintf(
				'%s classifies %s as %s, the base revision as %s: an entry keeps a class that says as much of its gap.',
				$dataFile,
				$at,
				$class,
				$baseClass,
			);
		}

		return null;
	}

	/**
	 * The entry of each gap: its own key, else an entry of an identical gap of the same method no gap holds.
	 *
	 * @param array<string, array{key: string, scope: string, file: string, start: int, end: int, lines: int}> $gaps
	 * @param array<string, array<string, mixed>> $entries
	 * @return array<string, string>
	 */
	private static function entriesOfGaps(array $gaps, array $entries): array
	{
		$entryOf = [];
		$spare = [];
		foreach ($gaps as $key => $gap) {
			if (isset($entries[$key])) {
				$entryOf[$key] = $key;
			}
		}

		foreach ($entries as $key => $entry) {
			if (!isset($gaps[$key])) {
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
