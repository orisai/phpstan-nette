<?php declare(strict_types = 1);

namespace OrisaiText;

use RuntimeException;

final class Text
{

	public const Rules = [
		'comment-above-declaration' => 'A `//`, `#` or `/* */` comment directly above a declaration: make it a docblock or delete it.',
		'summary-length' => 'A docblock summary longer than two lines: shorten it, move parameter and return meanings to @param and @return, rationale to the internal docs.',
		'nullable-tag' => 'A `?Type` in a PHPDoc tag: write `Type|null`.',
		'date' => 'A date: drop it, the history is in git.',
		'commit-hash' => 'A commit hash: drop it or name what the commit changed.',
		'task-number' => 'A task, round, ticket or ruling number: drop it.',
		'history-word' => 'History or decision wording: state the current rule without how or by whom it came to be.',
		'empty-todo' => 'A TODO or FIXME without content: write what is to be done, in the follow-ups doc, or delete it.',
		'absolute-path' => 'An absolute path of a machine: use a path relative to the repository or a generic one.',
		'scratch-path' => 'A session or scratch path: drop it, the reader has the repository, not the session.',
		'private-name' => 'A private name: replace it with a generic description or an invented name.',
		'broken-link' => 'A relative link or anchor that does not resolve: fix the target.',
		'unreachable-doc' => 'A doc no index links to: link it from its README index.',
	];

	/** Rules whose violations are fixed, never kept in the baseline. */
	public const NeverBaselined = ['private-name'];

	private const Months = 'January|February|March|April|May|June|July|August|September|October|November|December';

	/**
	 * @param array{paths: list<string>, exclude?: list<string>, rules?: array<string, array{exclude?: list<string>}>, index?: array{roots: list<string>, docs: list<string>}} $config
	 * @param list<string>|null $privateWords null skips the private-name rule
	 * @return list<array{rule: string, file: string, line: int, text: string, key: string}>
	 */
	public static function scan(string $root, array $config, ?array $privateWords): array
	{
		$files = self::files($root, $config['paths'], $config['exclude'] ?? []);
		$found = [];
		foreach ($files as $file) {
			$content = (string) file_get_contents($root . '/' . $file);
			foreach (self::scanFile($root, $file, $content, $privateWords) as $violation) {
				$found[] = $violation;
			}
		}

		if (isset($config['index'])) {
			foreach (self::unreachable($root, $files, $config['index']['roots'], $config['index']['docs']) as $violation) {
				$found[] = $violation;
			}
		}

		$kept = [];
		foreach ($found as $violation) {
			if (!self::matchesAny($violation['file'], $config['rules'][$violation['rule']]['exclude'] ?? [])) {
				$kept[] = $violation;
			}
		}

		return self::keyed($kept);
	}

	/**
	 * @param list<string>|null $privateWords null skips the private-name rule
	 * @return list<array{rule: string, file: string, line: int, text: string}>
	 */
	public static function scanFile(string $root, string $file, string $content, ?array $privateWords): array
	{
		$found = [];
		$segments = [];
		if (substr($file, -4) === '.php') {
			$tokens = token_get_all($content);
			foreach (self::declarationComments($tokens) as $violation) {
				$found[] = ['file' => $file] + $violation;
			}

			foreach ($tokens as $token) {
				if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
					$segments[] = [$token[1], $token[2]];
					if ($token[0] === T_DOC_COMMENT) {
						foreach (self::docComment($token[1], $token[2]) as $violation) {
							$found[] = ['file' => $file] + $violation;
						}
					}
				}
			}
		} elseif (substr($file, -3) === '.md' || preg_match('~(?:^|/)(?:Makefile|[^/]+\.(?:ya?ml|neon|sh|xml|dist|ini))$~', $file) === 1) {
			$segments[] = [$content, 1];
		}

		if (substr($file, -3) === '.md') {
			foreach (self::brokenLinks($root, $file, $content) as [$target, $line]) {
				$found[] = ['rule' => 'broken-link', 'file' => $file, 'line' => $line, 'text' => $target];
			}
		}

		foreach (self::lines([[$content, 1]]) as [$text, $line]) {
			foreach (self::anywhere($text, $privateWords) as $rule) {
				$found[] = ['rule' => $rule, 'file' => $file, 'line' => $line, 'text' => trim($text)];
			}
		}

		foreach (self::lines($segments) as [$text, $line]) {
			foreach (self::wording($text) as $rule) {
				$found[] = ['rule' => $rule, 'file' => $file, 'line' => $line, 'text' => trim($text)];
			}
		}

		return $found;
	}

	/**
	 * @return list<string> the names of a list file: one per line, `#` starts a comment line
	 */
	public static function privateWords(string $list): array
	{
		$words = [];
		foreach (explode("\n", $list) as $row) {
			$row = trim($row);
			if ($row !== '' && $row[0] !== '#') {
				$words[] = $row;
			}
		}

		return $words;
	}

	/**
	 * @param list<array{rule: string, file: string, line: int, text: string, key: string}> $violations
	 * @param array<string, array{key: string, rule: string, file: string}> $baseline
	 * @param array<string, array{key: string, rule: string, file: string}>|null $base the base revision's baseline, null when it has none
	 * @return list<string> failure messages
	 */
	public static function check(array $violations, array $baseline, ?array $base, string $baselineName): array
	{
		$failures = [];
		$current = [];
		foreach ($violations as $violation) {
			$current[$violation['key']] = true;
			if (!isset($baseline[$violation['key']])) {
				$failures[] = sprintf(
					"%s:%d: [%s] %s\n    %s",
					$violation['file'],
					$violation['line'],
					$violation['rule'],
					self::Rules[$violation['rule']],
					self::excerpt($violation['text'])
				);
			}
		}

		foreach ($baseline as $key => $entry) {
			if (!isset($current[$key])) {
				$failures[] = sprintf('%s: the entry %s matches no violation any more: remove it.', $baselineName, $key);
			} elseif (in_array($entry['rule'], self::NeverBaselined, true)) {
				$failures[] = sprintf('%s: the entry %s is of a rule that is never baselined: fix it.', $baselineName, $key);
			} elseif ($base !== null && !isset($base[$key])) {
				$failures[] = sprintf('%s: the entry %s is new against the base revision: fix the violation instead.', $baselineName, $key);
			}
		}

		return $failures;
	}

	/**
	 * @return array<string, array{key: string, rule: string, file: string}>
	 */
	public static function baseline(string $json, string $name): array
	{
		$data = json_decode($json, true);
		if (!is_array($data) || !isset($data['violations']) || !is_array($data['violations'])) {
			throw new RuntimeException(sprintf('%s is not a baseline: {"violations": [{"key": …, "rule": …, "file": …}]}.', $name));
		}

		$entries = [];
		foreach ($data['violations'] as $entry) {
			if (!is_array($entry) || !is_string($entry['key'] ?? null) || !isset(self::Rules[$entry['rule'] ?? ''])) {
				throw new RuntimeException(sprintf('%s holds an entry without a key or with an unknown rule.', $name));
			}

			$entries[$entry['key']] = $entry;
		}

		return $entries;
	}

	/**
	 * @param list<array{rule: string, file: string, line: int, text: string, key: string}> $violations
	 */
	public static function writeBaseline(array $violations): string
	{
		$entries = [];
		foreach ($violations as $violation) {
			if (!in_array($violation['rule'], self::NeverBaselined, true)) {
				$entries[] = [
					'key' => $violation['key'],
					'rule' => $violation['rule'],
					'file' => $violation['file'],
					'at' => $violation['line'],
				];
			}
		}

		usort($entries, static fn (array $a, array $b): int => [$a['file'], $a['at'], $a['key']] <=> [$b['file'], $b['at'], $b['key']]);

		$json = (string) json_encode(['violations' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return preg_replace_callback('~^(?: {4})+~m', static fn (array $match): string => str_repeat("\t", intdiv(strlen($match[0]), 4)), $json) . "\n";
	}

	/**
	 * @param list<array{rule: string, file: string, line: int, text: string}> $violations
	 * @return list<array{rule: string, file: string, line: int, text: string, key: string}>
	 */
	public static function keyed(array $violations): array
	{
		usort($violations, static fn (array $a, array $b): int => [$a['file'], $a['line'], $a['rule']] <=> [$b['file'], $b['line'], $b['rule']]);
		$seen = [];
		foreach ($violations as $index => $violation) {
			$key = sprintf(
				'%s:%s#%s',
				$violation['file'],
				$violation['rule'],
				substr(sha1((string) preg_replace('~\s+~', ' ', trim($violation['text']))), 0, 12)
			);
			$seen[$key] = ($seen[$key] ?? 0) + 1;
			$violations[$index]['key'] = $seen[$key] === 1 ? $key : $key . '~' . $seen[$key];
		}

		return $violations;
	}

	/**
	 * The files of the paths: in a git work tree those git tracks or would add, elsewhere every file.
	 *
	 * @param list<string> $paths
	 * @param list<string> $exclude
	 * @return list<string>
	 */
	public static function files(string $root, array $paths, array $exclude): array
	{
		$files = [];
		if (file_exists($root . '/.git')) {
			$listed = (string) shell_exec(sprintf(
				'git -C %s ls-files -z --cached --others --exclude-standard -- %s',
				escapeshellarg($root),
				implode(' ', array_map('escapeshellarg', $paths))
			));
			foreach (explode("\0", $listed) as $file) {
				if ($file !== '' && is_file($root . '/' . $file)) {
					$files[] = $file;
				}
			}
		} else {
			foreach ($paths as $path) {
				$full = $root . '/' . $path;
				if (is_file($full)) {
					$files[] = $path;
				} elseif (is_dir($full)) {
					$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
					foreach ($iterator as $item) {
						if ($item->isFile()) {
							$files[] = $path . '/' . substr($item->getPathname(), strlen($full) + 1);
						}
					}
				}
			}
		}

		$files = array_values(array_filter(array_unique($files), static fn (string $file): bool => !self::matchesAny($file, $exclude)));
		sort($files);

		return $files;
	}

	/**
	 * @param list<string> $patterns globs: `*` within a directory, `**` across directories
	 */
	public static function matchesAny(string $file, array $patterns): bool
	{
		foreach ($patterns as $pattern) {
			$regex = strtr(preg_quote($pattern, '~'), ['\*\*/' => '(?:.*/)?', '\*\*' => '.*', '\*' => '[^/]*', '\?' => '[^/]']);
			if (preg_match('~^' . $regex . '$~', $file) === 1) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string> the rules the line breaks
	 * @param list<string>|null $privateWords
	 */
	private static function anywhere(string $text, ?array $privateWords): array
	{
		$rules = [];
		if (preg_match('~(?<![\w.\x7e-])/(?:home|Users|root)/[\w.-]|(?<![\w.\x7e-])/mnt/[a-z]/|(?<![\w%\\\\])[A-Z]:\\\\(?:Users|Windows|[\w.-]+\\\\)~', $text) === 1) {
			$rules[] = 'absolute-path';
		}

		if (preg_match('~claude[-]scratch|\.claude[/]|docs[/]superpowers|\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b~i', $text) === 1) {
			$rules[] = 'scratch-path';
		}

		if ($privateWords !== null && $privateWords !== [] && preg_match(self::wordsRegex($privateWords), $text) === 1) {
			$rules[] = 'private-name';
		}

		return $rules;
	}

	/**
	 * @return list<string> the rules the line of a comment or a doc breaks
	 */
	private static function wording(string $text): array
	{
		$months = '(?:' . self::Months . ')';
		$patterns = [
			'date' => '~\b(?:19|20)\d\d-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])\b'
				. '|\b' . $months . '\s+\d{1,2}(?:st|nd|rd|th)?,?\s+(?:19|20)\d\d\b'
				. '|\b\d{1,2}(?:st|nd|rd|th)?\s+' . $months . ',?\s+(?:19|20)\d\d\b~',
			'commit-hash' => '~(?<![\w.\-#/@$])(?=[0-9a-f]*[0-9])(?=[0-9a-f]*[a-f])[0-9a-f]{7,40}(?![\w\-])~',
			'task-number' => '~\b(?:task|round|ruling|ticket)\s*#?\d+[a-z]?\b(?!-\d)~i',
			'history-word' => '~\b(?:previously|rulings?|(?:owner|coordinator|reviewer|agent|user)(?:\'s)?\s+(?:ruling|decision|decided|confirmed|approved|asked|default|reading)|(?:we|was|were|has\s+been|have\s+been)\s+decided|decided\s+(?:to|that|on|against))\b~i',
			'empty-todo' => '~(?:^|[\s/*#])(?:TODO|FIXME|XXX)\b[\s:.\-]*(?:\*/)?\s*$~',
		];
		$rules = [];
		foreach ($patterns as $rule => $pattern) {
			if (preg_match($pattern, $text) === 1) {
				$rules[] = $rule;
			}
		}

		return $rules;
	}

	/**
	 * @param list<string> $words
	 */
	private static function wordsRegex(array $words): string
	{
		usort($words, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

		return '~(?<![\p{L}\p{N}_])(?:' . implode('|', array_map(static fn (string $word): string => preg_quote($word, '~'), $words)) . ')(?![\p{L}\p{N}_])~iu';
	}

	/**
	 * @param list<array{string, int}> $segments text and its first line
	 * @return list<array{string, int}>
	 */
	private static function lines(array $segments): array
	{
		$lines = [];
		foreach ($segments as [$text, $first]) {
			foreach (explode("\n", $text) as $offset => $line) {
				$lines[] = [$line, $first + $offset];
			}
		}

		return $lines;
	}

	/**
	 * @return list<array{rule: string, line: int, text: string}>
	 */
	private static function docComment(string $text, int $line): array
	{
		$found = [];
		$summary = [];
		$inTags = false;
		foreach (explode("\n", $text) as $offset => $row) {
			$content = trim((string) preg_replace('~^\s*(?:/\*\*|\*/|\*(?!/))~', '', $row));
			$content = trim((string) preg_replace('~\*/$~', '', $content));
			if (preg_match('~^@[\w\-\\\\]+~', $content) === 1) {
				$inTags = true;
				if (preg_match('~^@[\w\-\\\\]+\s+(.*)$~', $content, $match) === 1 && preg_match('~(?:^|[\s<,(|&:{])\?(?=[\\\\A-Za-z_])~', self::tagType($match[1])) === 1) {
					$found[] = ['rule' => 'nullable-tag', 'line' => $line + $offset, 'text' => $content];
				}
			} elseif (!$inTags && $content !== '') {
				$summary[] = $content;
			}
		}

		if (count($summary) > 2) {
			$found[] = ['rule' => 'summary-length', 'line' => $line, 'text' => implode(' ', $summary)];
		}

		return $found;
	}

	/**
	 * The type part of a tag's text: up to the first space outside brackets.
	 */
	private static function tagType(string $text): string
	{
		$depth = 0;
		$length = strlen($text);
		for ($i = 0; $i < $length; $i++) {
			$char = $text[$i];
			if (strpos('<({[', $char) !== false) {
				$depth++;
			} elseif (strpos('>)}]', $char) !== false) {
				$depth--;
			} elseif ($depth <= 0 && ($char === ' ' || $char === "\t") && !self::continuesType($text, $i)) {
				return substr($text, 0, $i);
			}
		}

		return $text;
	}

	private static function continuesType(string $text, int $space): bool
	{
		return preg_match('~[:|&]\s*$~', substr($text, 0, $space)) === 1 || preg_match('~^\s*[|&]~', substr($text, $space)) === 1;
	}

	/**
	 * @param list<mixed> $tokens
	 * @return list<array{rule: string, line: int, text: string}>
	 */
	private static function declarationComments(array $tokens): array
	{
		$found = [];
		$modifiers = self::tokenIds(['T_ABSTRACT', 'T_FINAL', 'T_PUBLIC', 'T_PROTECTED', 'T_PRIVATE', 'T_STATIC', 'T_VAR', 'T_READONLY', 'T_PUBLIC_SET', 'T_PROTECTED_SET', 'T_PRIVATE_SET']);
		$typeTokens = self::tokenIds(['T_STRING', 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE', 'T_NS_SEPARATOR', 'T_ARRAY', 'T_CALLABLE']);
		$classLike = self::tokenIds(['T_CLASS', 'T_INTERFACE', 'T_TRAIT', 'T_ENUM']);
		$attribute = defined('T_ATTRIBUTE') ? constant('T_ATTRIBUTE') : null;
		$stack = [];
		$opensClass = false;
		$pending = null;
		$afterModifier = false;
		$previous = null;
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			$token = $tokens[$i];
			$id = is_array($token) ? $token[0] : $token;
			$text = is_array($token) ? $token[1] : $token;
			if ($id === T_WHITESPACE) {
				if (substr_count($text, "\n") > 1) {
					$pending = null;
				}

				continue;
			}

			$inClass = $stack !== [] && end($stack) === 'class';
			if ($id === T_COMMENT) {
				if (strpos($text, '#[') === 0) {
					continue;
				}

				$startsLine = $previous === null || $previous === T_OPEN_TAG || ($i > 0 && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_WHITESPACE && strpos($tokens[$i - 1][1], "\n") !== false);
				if (!$startsLine || preg_match('~^(?://|#|/\*)\s*(?:phpcs:|@phpstan-|@psalm-|@codeCoverageIgnore|@infection-|@noinspection)~', $text) === 1) {
					$pending = null;
				} elseif ($pending === null) {
					$pending = ['line' => $token[2], 'text' => trim($text)];
				} else {
					$pending['text'] .= ' ' . trim($text);
				}

				if (substr($text, -1) === "\n" && $pending !== null && $i + 1 < $count && is_array($tokens[$i + 1]) && $tokens[$i + 1][0] === T_WHITESPACE && strpos($tokens[$i + 1][1], "\n") !== false) {
					$pending = null;
				}

				$previous = $id;
				continue;
			}

			if ($id === T_DOC_COMMENT || $id === T_OPEN_TAG) {
				$previous = $id;
				continue;
			}

			if ($attribute !== null && $id === $attribute) {
				$depth = 1;
				for ($i++; $i < $count && $depth > 0; $i++) {
					$inner = $tokens[$i];
					if ($inner === '[' || $inner === ']') {
						$depth += $inner === '[' ? 1 : -1;
					}
				}

				$i--;
				$previous = $id;
				continue;
			}

			$declaration = false;
			if (in_array($id, $classLike, true) && $previous !== T_DOUBLE_COLON && $previous !== T_NEW && $previous !== T_OBJECT_OPERATOR) {
				$opensClass = true;
				$declaration = true;
			} elseif ($id === T_FUNCTION) {
				$next = self::nextSignificant($tokens, $i);
				$declaration = $next !== '(' && !($next === '&' && self::nextSignificant($tokens, self::nextIndex($tokens, $i)) === '(');
			} elseif ($id === T_CONST || ($id === T_CASE && $inClass)) {
				$declaration = $inClass || $stack === [] || end($stack) === 'namespace';
			} elseif (in_array($id, $modifiers, true)) {
				$afterModifier = $inClass;
				$previous = $id;
				continue;
			} elseif ($inClass && $afterModifier && (in_array($id, $typeTokens, true) || in_array($id, ['?', '|', '&', '(', ')'], true))) {
				$previous = $id;
				continue;
			} elseif ($inClass && $afterModifier && $id === T_VARIABLE) {
				$declaration = true;
			} elseif ($previous === T_NEW && in_array($id, $classLike, true)) {
				$opensClass = true;
			}

			if ($previous === T_NEW && $id === T_CLASS) {
				$opensClass = true;
			}

			if ($declaration && $pending !== null) {
				$found[] = ['rule' => 'comment-above-declaration', 'line' => $pending['line'], 'text' => $pending['text']];
			}

			$pending = null;
			$afterModifier = false;
			if ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
				$stack[] = $opensClass ? 'class' : ($previous === T_NAMESPACE || self::namespaceBrace($tokens, $i) ? 'namespace' : 'other');
				$opensClass = false;
			} elseif ($id === '}') {
				array_pop($stack);
			} elseif ($id === ';' && !$inClass) {
				$opensClass = false;
			}

			$previous = $id;
		}

		return $found;
	}

	/**
	 * @param list<mixed> $tokens
	 */
	private static function namespaceBrace(array $tokens, int $brace): bool
	{
		for ($i = $brace - 1; $i >= 0; $i--) {
			$id = is_array($tokens[$i]) ? $tokens[$i][0] : $tokens[$i];
			if ($id === T_NAMESPACE) {
				return true;
			}

			if (!in_array($id, self::tokenIds(['T_WHITESPACE', 'T_STRING', 'T_NAME_QUALIFIED', 'T_NS_SEPARATOR', 'T_COMMENT', 'T_DOC_COMMENT']), true)) {
				return false;
			}
		}

		return false;
	}

	/**
	 * @param list<mixed> $tokens
	 * @return string|int|null the id of the next token that is no whitespace or comment
	 */
	private static function nextSignificant(array $tokens, int $index)
	{
		$next = self::nextIndex($tokens, $index);
		if ($next === null) {
			return null;
		}

		return is_array($tokens[$next]) ? $tokens[$next][0] : $tokens[$next];
	}

	/**
	 * @param list<mixed> $tokens
	 */
	private static function nextIndex(array $tokens, int $index): ?int
	{
		$count = count($tokens);
		for ($i = $index + 1; $i < $count; $i++) {
			if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
				return $i;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $names
	 * @return list<int>
	 */
	private static function tokenIds(array $names): array
	{
		$ids = [];
		foreach ($names as $name) {
			if (defined($name)) {
				$ids[] = constant($name);
			}
		}

		return $ids;
	}

	/**
	 * @return list<array{string, int}> the target of each relative link that does not resolve, and its line
	 */
	private static function brokenLinks(string $root, string $file, string $content): array
	{
		$broken = [];
		foreach (self::markdownLinks($file, $content) as [$target, $path, $anchor, $line]) {
			if ($path === null || !file_exists($root . '/' . $path)) {
				$broken[] = [$target, $line];
			} elseif ($anchor !== null && substr($path, -3) === '.md' && !in_array($anchor, self::anchors((string) file_get_contents($root . '/' . $path)), true)) {
				$broken[] = [$target, $line];
			}
		}

		return $broken;
	}

	/**
	 * @return list<array{string, string|null, string|null, int}> each relative link: its target, the path it resolves to
	 *     from the repository root (null when it leaves the repository), its anchor and its line
	 */
	private static function markdownLinks(string $file, string $content): array
	{
		$links = [];
		foreach (explode("\n", self::withoutCode($content)) as $offset => $row) {
			preg_match_all('~\]\(\s*<?([^)\s>]*)>?(?:\s+"[^"]*")?\s*\)|^\s*\[[^\]]+\]:\s*<?(\S+?)>?(?:\s+"[^"]*")?\s*$~', $row, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				$target = $match[1] !== '' ? $match[1] : ($match[2] ?? '');
				if ($target === '' || preg_match('~^(?:[a-z][a-z0-9+.\-]*:|//)~i', $target) === 1) {
					continue;
				}

				$hash = strpos($target, '#');
				$path = $hash === false ? $target : substr($target, 0, $hash);
				$anchor = $hash === false ? null : rawurldecode(substr($target, $hash + 1));
				$resolved = $path === '' ? $file : self::resolve(dirname($file), rawurldecode($path));
				$links[] = [$target, $resolved, $anchor, $offset + 1];
			}
		}

		return $links;
	}

	private static function resolve(string $directory, string $path): ?string
	{
		$parts = [];
		foreach (explode('/', ($path[0] === '/' ? '' : $directory . '/') . $path) as $part) {
			if ($part === '' || $part === '.') {
				continue;
			}

			if ($part === '..') {
				if ($parts === []) {
					return null;
				}

				array_pop($parts);
			} else {
				$parts[] = $part;
			}
		}

		return $parts === [] ? '.' : implode('/', $parts);
	}

	/**
	 * Markdown without fenced code blocks and code spans, the lines kept.
	 */
	private static function withoutCode(string $content): string
	{
		$rows = explode("\n", $content);
		$fence = null;
		foreach ($rows as $index => $row) {
			if (preg_match('#^\s*(`{3,}|~{3,})#', $row, $match) === 1) {
				if ($fence === null) {
					$fence = $match[1][0];
					$rows[$index] = '';
					continue;
				}

				if ($match[1][0] === $fence) {
					$fence = null;
					$rows[$index] = '';
					continue;
				}
			}

			$rows[$index] = $fence !== null ? '' : (string) preg_replace('~(`+).+?\1~', '', $row);
		}

		return implode("\n", $rows);
	}

	/**
	 * @return list<string> the anchors GitHub gives the headings of a Markdown file, and its explicit ids
	 */
	private static function anchors(string $content): array
	{
		$anchors = [];
		$seen = [];
		$rows = explode("\n", $content);
		$fence = null;
		foreach ($rows as $row) {
			if (preg_match('#^\s*(`{3,}|~{3,})#', $row, $match) === 1) {
				$fence = $fence === null ? $match[1][0] : ($match[1][0] === $fence ? null : $fence);
				continue;
			}

			if ($fence !== null) {
				continue;
			}

			preg_match_all('~<a\s+(?:name|id)="([^"]+)"~', $row, $ids);
			foreach ($ids[1] as $id) {
				$anchors[] = $id;
			}

			if (preg_match('~^#{1,6}\s+(.+?)\s*#*\s*$~', $row, $heading) !== 1) {
				continue;
			}

			$text = (string) preg_replace('~\[([^\]]*)\]\([^)]*\)~', '$1', $heading[1]);
			$slug = str_replace(' ', '-', (string) preg_replace('~[^\p{L}\p{N}\p{M} _\-]~u', '', mb_strtolower(trim($text))));
			$seen[$slug] = isset($seen[$slug]) ? $seen[$slug] + 1 : 0;
			$anchors[] = $seen[$slug] === 0 ? $slug : $slug . '-' . $seen[$slug];
		}

		return $anchors;
	}

	private static function excerpt(string $text): string
	{
		$text = (string) preg_replace('~\s+~', ' ', trim($text));

		return mb_strlen($text) > 160 ? mb_substr($text, 0, 157) . '...' : $text;
	}

	/**
	 * @param list<string> $files
	 * @param list<string> $roots
	 * @param list<string> $docs
	 * @return list<array{rule: string, file: string, line: int, text: string}>
	 */
	private static function unreachable(string $root, array $files, array $roots, array $docs): array
	{
		$markdown = array_values(array_filter($files, static fn (string $file): bool => substr($file, -3) === '.md'));
		$reached = [];
		$queue = array_values(array_filter($roots, static fn (string $file): bool => in_array($file, $markdown, true)));
		while ($queue !== []) {
			$file = array_shift($queue);
			if (isset($reached[$file])) {
				continue;
			}

			$reached[$file] = true;
			foreach (self::markdownLinks($file, (string) file_get_contents($root . '/' . $file)) as [, $path]) {
				if ($path === null) {
					continue;
				}

				foreach ($markdown as $candidate) {
					if ($candidate === $path || ($path === '.' || strpos($candidate, rtrim($path, '/') . '/') === 0) && is_dir($root . '/' . $path)) {
						$queue[] = $candidate;
					}
				}
			}
		}

		$found = [];
		foreach ($markdown as $file) {
			if (!isset($reached[$file]) && self::matchesAny($file, $docs)) {
				$found[] = ['rule' => 'unreachable-doc', 'file' => $file, 'line' => 1, 'text' => $file];
			}
		}

		return $found;
	}

}
