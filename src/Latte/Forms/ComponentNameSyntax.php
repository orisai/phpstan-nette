<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use function implode;
use function in_array;
use function sort;
use function strlen;
use function strpos;
use function substr;
use function trim;

/**
 * Reads a form macro argument as a component name or a name pattern, whose segments may be DYNAMIC_SEGMENT: an
 * interpolated value (`rows-{$id}`) or a whole argument that is a value (`{input $x}`).
 */
final class ComponentNameSyntax
{

	public const DYNAMIC_SEGMENT = '*';

	private const INTERPOLATION_MARK = "\0";

	private function __construct()
	{
	}

	public static function literalName(?string $word): ?string
	{
		if ($word === null) {
			return null;
		}

		$word = self::dequote(trim($word));
		foreach (ComponentPath::split($word) as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return null;
			}
		}

		return $word;
	}

	/**
	 * @param list<array{bool, string}> $parts each part is [isLiteral, literal text]
	 */
	public static function interpolatedPattern(array $parts): ?string
	{
		$marked = '';
		foreach ($parts as [$isLiteral, $text]) {
			if ($isLiteral && strpos($text, self::INTERPOLATION_MARK) !== false) {
				return null;
			}

			$marked .= $isLiteral ? $text : self::INTERPOLATION_MARK;
		}

		return self::markedPattern($marked);
	}

	public static function isDynamic(string $segment): bool
	{
		return $segment === self::DYNAMIC_SEGMENT;
	}

	public static function hasDynamicSegment(string $pattern): bool
	{
		return in_array(self::DYNAMIC_SEGMENT, ComponentPath::split($pattern), true);
	}

	/**
	 * @param list<array{int, string}> $names
	 * @return list<array{int, string}>
	 */
	public static function sortedNames(array $names): array
	{
		sort($names);

		return $names;
	}

	public static function dequote(string $value): string
	{
		$length = strlen($value);
		if ($length >= 2 && ($value[0] === "'" || $value[0] === '"') && $value[$length - 1] === $value[0]) {
			return (string) substr($value, 1, -1);
		}

		return $value;
	}

	private static function markedPattern(string $marked): ?string
	{
		$segments = [];
		foreach (ComponentPath::split($marked) as $segment) {
			if (strpos($segment, self::INTERPOLATION_MARK) !== false) {
				$segments[] = self::DYNAMIC_SEGMENT;
			} elseif (ComponentPath::isValidSegment($segment)) {
				$segments[] = $segment;
			} else {
				return null;
			}
		}

		return implode('-', $segments);
	}

}
