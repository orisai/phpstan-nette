<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use function preg_match;
use function preg_replace;

/** A message of the Latte engine about a template, which names the place it is about. */
final class EngineMessage
{

	private const POSITION = 'on line \d+(?:(?: at|,) column \d+)?';

	public static function lineOf(string $message): int
	{
		return preg_match('~on line (\d+)~', $message, $m) === 1 ? (int) $m[1] : 1;
	}

	/** The message with neither the place of the finding nor the place the reported construct started at. */
	public static function withoutPosition(string $message): string
	{
		return (string) preg_replace(
			[
				'~ \((?:in \'[^\']*\' )?' . self::POSITION . '\)(?=\.?$)~D',
				'~(?: for element)? started ' . self::POSITION . '(?=\.?$)~D',
				'~ ' . self::POSITION . '(?=\.?$)~D',
			],
			'',
			$message,
		);
	}

}
