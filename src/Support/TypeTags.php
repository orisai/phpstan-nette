<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function array_merge;
use function preg_match_all;
use const PREG_SET_ORDER;

/**
 * The PHPDoc tags PHPStan reads the same type from, in its order (`PhpDocNodeResolver`): a later one overrides an earlier.
 */
final class TypeTags
{

	public const Var = ['var', 'phan-var', 'psalm-var', 'phpstan-var'];

	public const Param = ['param', 'phan-param', 'psalm-param', 'phpstan-param'];

	public const Return = ['return', 'phan-return', 'phan-real-return', 'psalm-return', 'phpstan-return'];

	public const Extends = ['extends', 'phan-extends', 'phan-inherits', 'template-extends', 'phpstan-extends'];

	private function __construct()
	{
	}

	/**
	 * @param list<string> $tags
	 */
	public static function areIn(string $doc, array $tags): bool
	{
		return self::matches($doc, $tags, '') !== [];
	}

	/**
	 * What follows the tags, the one PHPStan takes last.
	 *
	 * @param list<string> $tags
	 * @param string $value pattern delimited by `~`
	 * @return list<array<int, string>> the match of each tag, its groups those of the value
	 */
	public static function matches(string $doc, array $tags, string $value, string $modifiers = ''): array
	{
		return array_merge(...self::grouped($doc, $tags, $value, $modifiers));
	}

	/**
	 * @param list<string> $tags
	 * @param string $value pattern delimited by `~`
	 * @return list<list<array<int, string>>> the matches of each tag name, the one PHPStan takes last
	 */
	public static function grouped(string $doc, array $tags, string $value, string $modifiers = ''): array
	{
		$groups = [];
		foreach ($tags as $tag) {
			preg_match_all('~@' . $tag . '(?![\w-])' . $value . '~' . $modifiers, $doc, $matches, PREG_SET_ORDER);
			$groups[] = $matches;
		}

		return $groups;
	}

}
