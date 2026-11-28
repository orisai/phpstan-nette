<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Tracing\Includes\IncludeAnswer;
use OriPhpstan\Nette\Tracing\Includes\IncludeResolver;
use OriPhpstan\Nette\Tracing\Includes\IncludeSite;
use function array_merge;
use function dirname;
use function file;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function ksort;
use function preg_match;
use function preg_split;
use function serialize;
use function sha1;
use function sha1_file;
use function strtolower;
use function substr;
use function token_get_all;
use function trim;
use const T_EVAL;
use const T_INCLUDE;
use const T_INCLUDE_ONCE;
use const T_REQUIRE;
use const T_REQUIRE_ONCE;
use const T_STRING;
use const T_VARIABLE;

// A resolver whose targets a comment on the include's line names (`// include-targets: parts/a.php parts/b.html`,
// relative to the including file); the variables are those the targets spell, every variable where a target reaches
// the scope otherwise or includes further. A line without the comment is not answered.
final class FixtureIncludeResolver implements IncludeResolver
{

	private const SCOPE_FUNCTIONS = ['extract', 'compact', 'get_defined_vars', 'parse_str'];

	private ?string $directory;

	// The directory of the targets PHPStan does not analyse, whose content the fingerprint covers.
	public function __construct(?string $directory = null)
	{
		$this->directory = $directory;
	}

	public function resolve(IncludeSite $site): ?IncludeAnswer
	{
		$lines = file($site->getFile());
		if (
			!is_array($lines)
			|| preg_match(
				'~//\s*include-targets:(.*)$~',
				$lines[$site->getLine() - 1] ?? '',
				$match,
			) !== 1
		) {
			return null;
		}

		$targets = [];
		$relatives = preg_split('~\s+~', trim($match[1]));
		foreach ($relatives === false ? [] : $relatives as $relative) {
			$targets[] = dirname($site->getFile()) . '/' . $relative;
		}

		$variables = [];
		foreach ($targets as $target) {
			$spelled = is_file($target) ? self::variables((string) file_get_contents($target)) : null;
			if ($spelled === null) {
				return IncludeAnswer::of($targets, null);
			}

			$variables = array_merge($variables, $spelled);
		}

		return IncludeAnswer::of($targets, $variables);
	}

	public function fingerprint(): string
	{
		$hashes = [];
		foreach ($this->directory === null ? [] : Finder::findFiles('*')->from($this->directory) as $file) {
			$hashes[(string) $file] = sha1_file((string) $file);
		}

		ksort($hashes);

		return sha1(serialize($hashes));
	}

	/**
	 * @return list<string>|null
	 */
	private static function variables(string $code): ?array
	{
		$variables = [];
		foreach (token_get_all($code) as $token) {
			if (!is_array($token)) {
				if ($token === '$') {
					return null;
				}

				continue;
			}

			if (in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL], true)) {
				return null;
			}

			if ($token[0] === T_VARIABLE) {
				$name = substr($token[1], 1);
				if ($name === 'GLOBALS') {
					return null;
				}

				$variables[] = $name;
			} elseif ($token[0] === T_STRING && in_array(strtolower($token[1]), self::SCOPE_FUNCTIONS, true)) {
				return null;
			}
		}

		return $variables;
	}

}
