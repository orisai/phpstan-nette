<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Runtime\Defaults;
use Latte\Token;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\OriginalNameCollisionMap;
use function array_keys;
use function preg_match_all;
use function preg_replace;
use function strtolower;

/**
 * Reports a filter or function called in another case than registered: Latte 2 resolves names
 * case-insensitively, Latte 3 case-sensitively.
 */
final class CaseMismatchScanner
{

	/** @var array<string, string> */
	private array $filterOriginalNames;

	/** @var array<string, string> */
	private array $functionOriginalNames;

	public function __construct(?HarvestedCustoms $harvested = null)
	{
		$harvested ??= HarvestedCustoms::empty();
		$defaults = new Defaults();

		$this->filterOriginalNames = self::merge(
			OriginalNameCollisionMap::build(self::origToLower($defaults->getFilters())),
			$harvested->getFilterOriginalNames(),
		);
		$this->functionOriginalNames = self::merge(
			OriginalNameCollisionMap::build(self::origToLower($defaults->getFunctions())),
			$harvested->getFunctionOriginalNames(),
		);
	}

	/**
	 * @param array<string, callable(mixed...): mixed> $names
	 * @return array<string, string> spelling => lowercase
	 */
	private static function origToLower(array $names): array
	{
		$map = [];
		foreach (array_keys($names) as $name) {
			$map[$name] = strtolower($name);
		}

		return $map;
	}

	/**
	 * @param array<Token> $tokens
	 * @return list<Diagnostic>
	 */
	public function scan(array $tokens): array
	{
		$diagnostics = [];

		foreach ($tokens as $token) {
			// n:attribute expressions are tokens of their own, not scanned (a known limitation).
			if ($token->type !== Token::MACRO_TAG) {
				continue;
			}

			$text = self::stripStringLiterals($token->text);
			$this->scanFilters($text, $token->line, $diagnostics);
			$this->scanFunctions($text, $token->line, $diagnostics);
		}

		return $diagnostics;
	}

	/**
	 * @param list<Diagnostic> $diagnostics
	 */
	private function scanFilters(string $text, int $line, array &$diagnostics): void
	{
		// A single `|` not adjacent to another `|` (excludes the `||` logical-or operator)
		// followed by an identifier.
		if (preg_match_all('/(?<!\|)\|(?!\|)\s*([A-Za-z_][A-Za-z0-9_]*)/', $text, $matches) < 1) {
			return;
		}

		foreach ($matches[1] as $name) {
			$this->reportIfMismatched(
				$name,
				$this->filterOriginalNames,
				'orisai.nette.latte.filterCaseMismatch',
				'filter',
				$line,
				$diagnostics,
			);
		}
	}

	/**
	 * @param list<Diagnostic> $diagnostics
	 */
	private function scanFunctions(string $text, int $line, array &$diagnostics): void
	{
		// An identifier immediately followed by '(' that is not itself preceded by '$', '->',
		// '::' or '\' (excludes variable-callable invocations, method calls, static calls and
		// namespaced calls).
		if (preg_match_all('/(?<![\w$>:\\\\])([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $text, $matches) < 1) {
			return;
		}

		foreach ($matches[1] as $name) {
			$this->reportIfMismatched(
				$name,
				$this->functionOriginalNames,
				'orisai.nette.latte.functionCaseMismatch',
				'function',
				$line,
				$diagnostics,
			);
		}
	}

	/**
	 * @param array<string, string> $originalNames
	 * @param list<Diagnostic> $diagnostics
	 */
	private function reportIfMismatched(
		string $name,
		array $originalNames,
		string $identifier,
		string $kind,
		int $line,
		array &$diagnostics
	): void
	{
		$orig = $originalNames[strtolower($name)] ?? null;
		if ($orig === null || $orig === $name) {
			return;
		}

		$diagnostics[] = new Diagnostic(
			$identifier,
			"Latte $kind '$name' differs in case from the registered '$orig'.",
			$line,
			"Latte 2.x resolves this case-insensitively, but Latte 3 makes $kind resolution case-sensitive and will "
			. 'break on upgrade.',
		);
	}

	/**
	 * @param array<string, string> $builtIn
	 * @param array<string, string> $harvested
	 * @return array<string, string>
	 */
	private static function merge(array $builtIn, array $harvested): array
	{
		foreach ($harvested as $lower => $orig) {
			if (!isset($builtIn[$lower])) {
				$builtIn[$lower] = $orig;
			}
		}

		return $builtIn;
	}

	private static function stripStringLiterals(string $text): string
	{
		$stripped = preg_replace(["/'(?:\\\\.|[^'\\\\])*'/", '/"(?:\\\\.|[^"\\\\])*"/'], '', $text);

		return $stripped ?? $text;
	}

}
