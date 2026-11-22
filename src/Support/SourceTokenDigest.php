<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function file_get_contents;
use function implode;
use function is_array;
use function is_file;
use function preg_replace;
use function sha1;
use function strncmp;
use function token_get_all;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

// A file's tokens without its layout: reformatting or commenting code must not re-analyse the files reading it.
final class SourceTokenDigest
{

	/** @var array<string, string> */
	private array $digests = [];

	public function of(string $file): string
	{
		$source = is_file($file) ? @file_get_contents($file) : false;
		if ($source === false) {
			return 'missing';
		}

		$contentHash = sha1($source);
		if (isset($this->digests[$contentHash])) {
			return $this->digests[$contentHash];
		}

		// Silenced: a fixture written for a newer PHP than the one running the analysis must not
		// print tokeniser notices; it is digested as whatever tokens it yields.
		$parts = [];
		foreach (@token_get_all($source) as $token) {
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

		return $this->digests[$contentHash] = sha1(implode("\x1e", $parts));
	}

}
