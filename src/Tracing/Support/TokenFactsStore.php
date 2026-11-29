<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function array_key_exists;
use function array_keys;
use function bin2hex;
use function count;
use function defined;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function implode;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_string;
use function ksort;
use function ltrim;
use function mkdir;
use function preg_match;
use function random_bytes;
use function rename;
use function serialize;
use function sha1;
use function str_replace;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function token_get_all;
use function unlink;
use function unserialize;
use const PHP_VERSION_ID;
use const SORT_STRING;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_STRING;

// What a file's tokens say (SourceTokenDigest, ClassLikeDeclarations), kept per file under the hash of the content
// they were read from: a run tokenises only the files whose content it has not seen. The token ids differ between
// PHP versions, so each version keeps its own store.
final class TokenFactsStore
{

	// Bumped whenever SourceTokenDigest or ClassLikeDeclarations answer differently for the same tokens.
	public const FORMAT_VERSION = 1;

	private ?string $directory;

	private FileHashes $fileHashes;

	/** @var array<string, array{string, string, list<array{string, bool}>, string}>|null */
	private ?array $stored = null;

	/** @var array<string, array{string, string, list<array{string, bool}>, string}> */
	private array $computed = [];

	/** @var array<string, array{string, list<array{string, bool}>, string}> */
	private array $memo = [];

	private int $tokenisedFiles = 0;

	private ?string $codeVersion;

	public function __construct(?string $directory = null, ?FileHashes $fileHashes = null, ?string $codeVersion = null)
	{
		$this->directory = $directory;
		$this->fileHashes = $fileHashes ?? new FileHashes();
		$this->codeVersion = $codeVersion;
	}

	public function digestOf(string $file): string
	{
		return $this->factsOf($file)[0];
	}

	/**
	 * @return list<array{string, bool}>
	 */
	public function declarationsIn(string $file): array
	{
		return $this->factsOf($file)[1];
	}

	// Whether the file names the symbol (lowercased) anywhere in its code: an over-approximation, a name in a namespace or
	// a use statement counts too.
	public function mentions(string $file, string $lowercaseName): bool
	{
		return strpos($this->factsOf($file)[2], "\n" . $lowercaseName . "\n") !== false;
	}

	public function tokenisedFiles(): int
	{
		return $this->tokenisedFiles;
	}

	public function flush(): void
	{
		if ($this->computed === [] || $this->directory === null) {
			return;
		}

		$entries = $this->read();
		foreach ($this->computed as $file => $entry) {
			$entries[$file] = $entry;
		}

		$this->computed = [];
		foreach ($entries as $file => $_) {
			if (!is_file($file)) {
				unset($entries[$file]);
			}
		}

		$this->stored = $entries;
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0777, true) && !is_dir($this->directory)) {
			return;
		}

		$path = $this->path();
		$temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
		if (@file_put_contents($temporary, serialize($entries)) === false || !@rename($temporary, $path)) {
			@unlink($temporary);

			return;
		}

		$stores = glob($this->directory . '/token-facts-' . PHP_VERSION_ID . '-*.ser');
		foreach ($stores === false ? [] : $stores as $other) {
			if ($other !== $path) {
				@unlink($other);
			}
		}
	}

	/**
	 * @return array{string, list<array{string, bool}>, string}
	 */
	private function factsOf(string $file): array
	{
		if (array_key_exists($file, $this->memo)) {
			return $this->memo[$file];
		}

		$hash = $this->fileHashes->of($file);
		if ($hash === '') {
			return $this->memo[$file] = [SourceTokenDigest::MISSING, [], "\n"];
		}

		$this->stored ??= $this->read();
		$stored = $this->stored[$file] ?? null;
		if ($stored !== null && $stored[0] === $hash) {
			return $this->memo[$file] = [$stored[1], $stored[2], $stored[3]];
		}

		$source = @file_get_contents($file);
		if ($source === false) {
			return $this->memo[$file] = [SourceTokenDigest::MISSING, [], "\n"];
		}

		$this->tokenisedFiles++;
		// Silenced: a file written for a newer PHP than the one running the analysis must not print tokeniser
		// notices; it is read as whatever tokens it yields.
		$tokens = @token_get_all($source);
		$facts = [SourceTokenDigest::ofTokens($tokens), ClassLikeDeclarations::ofTokens($tokens), self::names($tokens)];
		$this->computed[$file] = [sha1($source), $facts[0], $facts[1], $facts[2]];

		return $this->memo[$file] = $facts;
	}

	/**
	 * @return array<string, array{string, string, list<array{string, bool}>, string}>
	 */
	private function read(): array
	{
		if ($this->directory === null) {
			return [];
		}

		$contents = @file_get_contents($this->path());
		$entries = $contents === false ? false : @unserialize($contents, ['allowed_classes' => false]);
		if (!is_array($entries)) {
			return [];
		}

		$valid = [];
		foreach ($entries as $file => $entry) {
			if (is_string($file) && self::isEntry($entry)) {
				$valid[$file] = $entry;
			}
		}

		return $valid;
	}

	/**
	 * @param mixed $entry
	 * @phpstan-assert-if-true array{string, string, list<array{string, bool}>, string} $entry
	 */
	private static function isEntry($entry): bool
	{
		if (!is_array($entry) || count($entry) !== 4) {
			return false;
		}

		if (!is_string($entry[0] ?? null) || !is_string($entry[1] ?? null) || !is_array($entry[2] ?? null)) {
			return false;
		}

		if (!is_string($entry[3] ?? null)) {
			return false;
		}

		$index = 0;
		foreach ($entry[2] as $key => $declaration) {
			if ($key !== $index++ || !is_array($declaration) || count($declaration) !== 2) {
				return false;
			}

			if (!is_string($declaration[0] ?? null) || !is_bool($declaration[1] ?? null)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
	 */
	private static function names(array $tokens): string
	{
		$kinds = [T_STRING => true];
		// PHP 7.4 lexes a qualified name as T_STRING pieces.
		if (defined('T_NAME_QUALIFIED')) {
			$kinds[T_NAME_QUALIFIED] = true;
		}

		if (defined('T_NAME_FULLY_QUALIFIED')) {
			$kinds[T_NAME_FULLY_QUALIFIED] = true;
		}

		if (defined('T_NAME_RELATIVE')) {
			$kinds[T_NAME_RELATIVE] = true;
		}

		$names = [];
		foreach ($tokens as $token) {
			if (!is_array($token)) {
				continue;
			}

			if (isset($kinds[$token[0]])) {
				$name = $token[1];
			} elseif (
				// A string callable or class name reaches reflection too.
				$token[0] === T_CONSTANT_ENCAPSED_STRING
				&& preg_match(
					'~^([\'"])\\\\?([a-z_\\x80-\\xff][\\w\\x80-\\xff\\\\]*)\\1$~i',
					str_replace('\\\\', '\\', $token[1]),
					$match,
				) === 1
			) {
				$name = $match[2];
			} else {
				continue;
			}

			$name = strtolower(ltrim($name, '\\'));
			$names[$name] = true;
			$separator = strrpos($name, '\\');
			if ($separator !== false) {
				$names[substr($name, $separator + 1)] = true;
			}
		}

		ksort($names, SORT_STRING);

		return "\n" . implode("\n", array_keys($names)) . "\n";
	}

	private function path(): string
	{
		$this->codeVersion ??= substr(sha1(SourceTreeDigest::of(['Tracing/Support' => __DIR__])), 0, 16);

		return $this->directory . '/token-facts-' . PHP_VERSION_ID . '-' . self::FORMAT_VERSION . '-' . $this->codeVersion
			. '.ser';
	}

	public function __destruct()
	{
		$this->flush();
	}

}
