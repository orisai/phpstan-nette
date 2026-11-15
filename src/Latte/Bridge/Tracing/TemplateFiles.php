<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use function count;
use function explode;
use function implode;
use function strlen;
use function strncmp;
use function strpos;
use function substr;

// The file a template object renders, as one value a path can carry: a literal path, the alternatives a
// non-literal argument may name (patterns, literals, unknown), or the opaque marker.
/**
 * @phpstan-import-type Alternative from TemplatePathResolver
 */
final class TemplateFiles
{

	private const PREFIX = "\0alt:";

	private function __construct()
	{
	}

	/**
	 * @param list<Alternative> $alternatives
	 * @return string|false
	 */
	public static function encode(array $alternatives)
	{
		if (count($alternatives) === 1 && $alternatives[0]['kind'] === TemplatePathResolver::LITERAL) {
			return $alternatives[0]['path'];
		}

		$entries = [];
		$known = false;
		foreach ($alternatives as $alternative) {
			$entries[] = $alternative['kind'] . ':' . $alternative['path'];
			$known = $known || $alternative['kind'] !== TemplatePathResolver::UNKNOWN;
		}

		return $known ? self::PREFIX . implode("\n", $entries) : TemplateRegistry::FILE_OPAQUE;
	}

	public static function isAlternatives(string $file): bool
	{
		return strncmp($file, self::PREFIX, strlen(self::PREFIX)) === 0;
	}

	/**
	 * @return list<Alternative>
	 */
	public static function decode(string $file): array
	{
		$alternatives = [];
		foreach (explode("\n", substr($file, strlen(self::PREFIX))) as $entry) {
			$colon = (int) strpos($entry, ':');
			$kind = substr($entry, 0, $colon);
			$alternatives[] = [
				'kind' => $kind === TemplatePathResolver::LITERAL
					? TemplatePathResolver::LITERAL
					: ($kind === TemplatePathResolver::PATTERN ? TemplatePathResolver::PATTERN : TemplatePathResolver::UNKNOWN),
				'path' => substr($entry, $colon + 1),
			];
		}

		return $alternatives;
	}

}
