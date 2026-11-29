<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function implode;
use function is_array;
use function preg_replace;
use function sha1;
use function strncmp;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

// A file's tokens without its layout: reformatting or commenting code must not re-analyse the files reading it.
/**
 * @internal
 */
final class SourceTokenDigest
{

	public const MISSING = 'missing';

	private function __construct()
	{
	}

	/**
	 * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
	 */
	public static function ofTokens(array $tokens): string
	{
		$parts = [];
		foreach ($tokens as $token) {
			$id = is_array($token) ? $token[0] : -1;
			$text = is_array($token) ? $token[1] : $token;

			// PHP 7.4 lexes a PHP 8 attribute as a `#` comment; it may be an input, so it stays.
			if ($id === T_WHITESPACE || ($id === T_COMMENT && strncmp($text, '#[', 2) !== 0)) {
				continue;
			}

			if ($id === T_DOC_COMMENT) {
				// Doc comments carry tags and PHPDoc types, their layout carries nothing.
				$text = (string) preg_replace('~\s+~', ' ', $text);
			}

			$parts[] = $id . "\x1f" . $text;
		}

		return sha1(implode("\x1e", $parts));
	}

}
