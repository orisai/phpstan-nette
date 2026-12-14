<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use function array_keys;
use function file_get_contents;
use function is_string;
use function preg_match_all;
use function sort;
use const SORT_STRING;

final class FilterNameScan
{

	/**
	 * Every identifier that follows a `|` anywhere in the templates, a superset of their filter names.
	 *
	 * @param list<string> $files
	 * @return list<string>
	 */
	public static function scan(array $files): array
	{
		$names = [];
		foreach ($files as $file) {
			$source = @file_get_contents($file);
			if (!is_string($source) || preg_match_all('~\|\s*([A-Za-z_]\w*)~', $source, $matches) < 1) {
				continue;
			}

			foreach ($matches[1] as $name) {
				$names[$name] = true;
			}
		}

		$names = array_keys($names);
		sort($names, SORT_STRING);

		return $names;
	}

}
