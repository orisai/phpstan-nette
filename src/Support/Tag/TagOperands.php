<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Trace\Support\WrittenTags;
use function strpos;
use function strtok;

/**
 * What follows a tag in a docblock, of each line the tag opens; a mention in a sentence is no tag.
 */
final class TagOperands
{

	/**
	 * @return list<string>
	 */
	public static function all(string $tag, string $docComment): array
	{
		if (strpos($docComment, $tag) === false) {
			return [];
		}

		$operands = [];
		foreach (WrittenTags::ofText($docComment, $tag) as [$name, $written]) {
			if ($name === $tag) {
				$operands[] = $written;
			}
		}

		return $operands;
	}

	/**
	 * @return string|null null where the docblock does not write the tag
	 */
	public static function first(string $tag, ?string $docComment): ?string
	{
		return $docComment === null ? null : (self::all($tag, $docComment)[0] ?? null);
	}

	/**
	 * @return string the first operand of the tag, empty where there is none
	 */
	public static function firstWord(string $tag, ?string $docComment): string
	{
		return (string) strtok((string) self::first($tag, $docComment), " \t");
	}

}
