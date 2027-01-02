<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function strpos;
use function substr;

/**
 * The strings a template variable may be, where only literals give it a value: its declared type, a `{var}` or a
 * `{foreach}` of an array of them.
 */
final class ConstantVariable
{

	private const LITERAL = '(?:\'[^\'\\\\]*\'|"[^"\\\\]*")';

	/** A tag naming the variable to give it a value, or an assignment. */
	private const WRITTEN = '~\{(?:var|default|capture|define|block|snippet|parameters)\b[^}]*\$%1$s\b'
		. '|\bas\b[^}]*\$%1$s\b|\$%1$s\s*(?:[.+*/-]|\?\?)?=(?![=>])~';

	private const VAR = '~\{var\s+\$%1$s\s*=\s*(%2$s)\s*\}~';

	private const LOOP = '~(?:\{foreach|\bn:(?:inner-)?foreach=")\s*\[\s*(%2$s(?:\s*,\s*%2$s)*)\s*,?\s*\]\s+as\s+\$%1$s\s*["}]~';

	private const DECLARATION = '~\{varType\b[^}]*\}~';

	/** What may run without the tags written above it. */
	private const APART = '~\{(?:block|define|snippet|snippetArea|embed)\b|\bn:(?:inner-|tag-)?(?:block|define|snippet)\b~';

	private function __construct()
	{
	}

	/**
	 * @return list<string>|null null where another value may be given
	 */
	public static function strings(string $source, string $name, ?string $type): ?array
	{
		$source = (string) preg_replace(self::DECLARATION, '', $source);
		$quoted = preg_quote($name, '~');
		$written = (int) preg_match_all(sprintf(self::WRITTEN, $quoted), $source);
		if ($type !== null) {
			$union = '~^' . self::LITERAL . '(?:\s*\|\s*' . self::LITERAL . ')*$~D';

			return $written === 0 && preg_match($union, $type) === 1 ? self::literals($type) : null;
		}

		if ($written === 0 || preg_match(self::APART, $source) === 1) {
			return null;
		}

		$strings = [];
		$literal = 0;
		foreach ([self::VAR, self::LOOP] as $tag) {
			preg_match_all(sprintf($tag, $quoted, self::LITERAL), $source, $matches);
			$literal += count($matches[0]);
			foreach ($matches[1] as $literals) {
				$strings[] = self::literals($literals);
			}
		}

		preg_match('~\$' . $quoted . '\b.*~s', $source, $read);
		$first = $literal === 0 ? '' : self::firstWritten($source, $quoted);

		return $literal === $written && $first === ($read[0] ?? null)
			? array_values(array_unique(array_merge(...$strings)))
			: null;
	}

	public static function isWritten(string $source, string $name): bool
	{
		return preg_match(
			sprintf(self::WRITTEN, preg_quote($name, '~')),
			(string) preg_replace(self::DECLARATION, '', $source),
		) === 1;
	}

	/**
	 * The source from the variable the first literal is given to.
	 */
	private static function firstWritten(string $source, string $quoted): string
	{
		preg_match(sprintf(self::WRITTEN, $quoted), $source, $match);
		$tag = $match[0];
		$start = (int) strpos($source, $tag);

		return substr($source, $start + (int) strpos($tag, '$'));
	}

	/**
	 * @return list<string>
	 */
	private static function literals(string $source): array
	{
		preg_match_all('~' . self::LITERAL . '~', $source, $matches);
		$strings = [];
		foreach ($matches[0] as $literal) {
			$strings[] = substr($literal, 1, -1);
		}

		return $strings;
	}

}
