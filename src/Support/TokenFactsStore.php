<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function array_key_exists;
use function bin2hex;
use function count;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_string;
use function mkdir;
use function random_bytes;
use function rename;
use function serialize;
use function sha1;
use function token_get_all;
use function unlink;
use function unserialize;
use const PHP_VERSION_ID;

// What a file's tokens say (SourceTokenDigest, ClassLikeDeclarations), kept per file under the hash of the content
// they were read from: a run tokenises only the files whose content it has not seen. The token ids differ between
// PHP versions, so each version keeps its own store.
final class TokenFactsStore
{

	// Bumped whenever SourceTokenDigest or ClassLikeDeclarations answer differently for the same tokens.
	public const FORMAT_VERSION = 1;

	private ?string $directory;

	private FileHashes $fileHashes;

	/** @var array<string, array{string, string, list<array{string, bool}>}>|null */
	private ?array $stored = null;

	/** @var array<string, array{string, string, list<array{string, bool}>}> */
	private array $computed = [];

	/** @var array<string, array{string, list<array{string, bool}>}> */
	private array $memo = [];

	private int $tokenisedFiles = 0;

	public function __construct(?string $directory = null, ?FileHashes $fileHashes = null)
	{
		$this->directory = $directory;
		$this->fileHashes = $fileHashes ?? new FileHashes();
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
		}
	}

	/**
	 * @return array{string, list<array{string, bool}>}
	 */
	private function factsOf(string $file): array
	{
		if (array_key_exists($file, $this->memo)) {
			return $this->memo[$file];
		}

		$hash = $this->fileHashes->of($file);
		if ($hash === '') {
			return $this->memo[$file] = [SourceTokenDigest::MISSING, []];
		}

		$this->stored ??= $this->read();
		$stored = $this->stored[$file] ?? null;
		if ($stored !== null && $stored[0] === $hash) {
			return $this->memo[$file] = [$stored[1], $stored[2]];
		}

		$source = @file_get_contents($file);
		if ($source === false) {
			return $this->memo[$file] = [SourceTokenDigest::MISSING, []];
		}

		$this->tokenisedFiles++;
		// Silenced: a file written for a newer PHP than the one running the analysis must not print tokeniser
		// notices; it is read as whatever tokens it yields.
		$tokens = @token_get_all($source);
		$facts = [SourceTokenDigest::ofTokens($tokens), ClassLikeDeclarations::ofTokens($tokens)];
		$this->computed[$file] = [sha1($source), $facts[0], $facts[1]];

		return $this->memo[$file] = $facts;
	}

	/**
	 * @return array<string, array{string, string, list<array{string, bool}>}>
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
	 * @phpstan-assert-if-true array{string, string, list<array{string, bool}>} $entry
	 */
	private static function isEntry($entry): bool
	{
		if (!is_array($entry) || count($entry) !== 3) {
			return false;
		}

		if (!is_string($entry[0] ?? null) || !is_string($entry[1] ?? null) || !is_array($entry[2] ?? null)) {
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

	private function path(): string
	{
		return $this->directory . '/token-facts-' . self::FORMAT_VERSION . '-' . PHP_VERSION_ID . '.ser';
	}

	public function __destruct()
	{
		$this->flush();
	}

}
