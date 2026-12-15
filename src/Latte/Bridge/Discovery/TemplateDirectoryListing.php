<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use function implode;
use function is_dir;
use function scandir;
use function sha1;
use function sort;
use function strlen;
use function substr_compare;
use const SORT_STRING;

/**
 * The templates a directory lists, read by the formulas' reverse operation and re-digested by the PhpFactsCache
 * envelope: a template added to the directory changes no stat the resolver probed, only the listing.
 */
final class TemplateDirectoryListing
{

	public const SUFFIX = '.latte';

	private function __construct()
	{
	}

	/**
	 * @return list<string>
	 */
	public static function names(string $directory): array
	{
		// A missing directory and an empty one offer no view alike; the first template written into it moves the digest.
		if (!is_dir($directory)) {
			return [];
		}

		$entries = scandir($directory);
		if ($entries === false) {
			return []; // @codeCoverageIgnore an IO failure reading an existing directory
		}

		$suffixLength = strlen(self::SUFFIX);

		$names = [];
		foreach ($entries as $entry) {
			if (strlen($entry) > $suffixLength && substr_compare($entry, self::SUFFIX, -$suffixLength) === 0) {
				$names[] = $entry;
			}
		}

		sort($names, SORT_STRING);

		return $names;
	}

	public static function digest(string $directory): string
	{
		return self::digestOf(self::names($directory));
	}

	/**
	 * A digest of the names, kept in the envelope instead of the list, which would grow with every directory.
	 *
	 * @param list<string> $names
	 */
	public static function digestOf(array $names): string
	{
		return sha1(implode("\0", $names));
	}

}
