<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Compile\SliceClassName;
use Throwable;
use function array_key_first;
use function array_values;
use function basename;
use function glob;
use function implode;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function ksort;
use function preg_match;
use function sha1;
use function sort;
use function str_repeat;
use function strlen;
use function strncmp;
use function strtr;
use function uniqid;
use const SORT_STRING;

final class SiteScopeStore
{

	private string $storeDirPath;

	/**
	 * Loaded on first use only, so a run with narrowing off never reads the store directory.
	 *
	 * @var array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>|null
	 */
	private ?array $loadedEntries = null;

	public function __construct(string $storeDirPath)
	{
		$this->storeDirPath = $storeDirPath;
	}

	/** @return array{sha: string, vars: array<string, string>, args: array<string, string>}|null */
	public function get(string $key, string $expectedIncluderSha): ?array
	{
		$entry = $this->entries()[$key] ?? null;
		if ($entry === null || $entry['sha'] !== $expectedIncluderSha) {
			return null;
		}

		return $entry;
	}

	public function sliceHash(string $includerRel, string $includerSha): string
	{
		$slice = self::matchingSlice($this->entries(), $includerRel, $includerSha);
		self::deepKsort($slice);

		return sha1(self::exportArray($slice, 0));
	}

	/**
	 * The value `sliceHash()` gives an includer without matching entries, used without reading the store when
	 * narrowing is off.
	 */
	public static function emptySliceHash(): string
	{
		return sha1(self::exportArray([], 0));
	}

	public function hasSlice(string $includerRel): bool
	{
		return is_file(self::sliceFilePath($this->storeDirPath, $includerRel));
	}

	public function directory(): string
	{
		return $this->storeDirPath;
	}

	public function slicePath(string $includerRel): string
	{
		return self::sliceFilePath($this->storeDirPath, $includerRel);
	}

	public function firstSlicePath(): ?string
	{
		$files = glob($this->storeDirPath . '/LatteSlice_*.php');
		if ($files === false || $files === []) {
			return null;
		}

		sort($files, SORT_STRING);

		return $files[0];
	}

	/**
	 * @param list<string> $analyzedIncluderRels
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $entries
	 * @return list<string>
	 */
	public function replaceForIncluders(array $analyzedIncluderRels, array $entries): array
	{
		$merged = $this->merged($analyzedIncluderRels, $entries);

		$changed = [];
		foreach ($analyzedIncluderRels as $rel) {
			if (self::writeSliceIfChanged($this->storeDirPath, $rel, $merged)) {
				$changed[$rel] = $rel;
			}
		}

		$this->loadedEntries = $merged;

		ksort($changed, SORT_STRING);

		return array_values($changed);
	}

	/**
	 * The includers whose slices replaceForIncluders() would change, nothing written.
	 *
	 * @param list<string> $analyzedIncluderRels
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $entries
	 * @return list<string>
	 */
	public function outdatedIncluders(array $analyzedIncluderRels, array $entries): array
	{
		$merged = $this->merged($analyzedIncluderRels, $entries);
		$outdated = [];
		foreach ($analyzedIncluderRels as $rel) {
			if (!self::isCurrent($this->storeDirPath, $rel, self::exportSlice($rel, $merged))) {
				$outdated[] = $rel;
			}
		}

		sort($outdated, SORT_STRING);

		return $outdated;
	}

	/**
	 * @param list<string> $analyzedIncluderRels
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $entries
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private function merged(array $analyzedIncluderRels, array $entries): array
	{
		$merged = $this->entries();

		foreach ($analyzedIncluderRels as $rel) {
			$prefix = $rel . '#';
			foreach ($merged as $key => $existing) {
				if (strncmp($key, $prefix, strlen($prefix)) === 0) {
					unset($merged[$key]);
				}
			}
		}

		foreach ($entries as $key => $entry) {
			$merged[$key] = $entry;
		}

		self::deepKsort($merged);

		return $merged;
	}

	/**
	 * Removes every slice whose recorded includer is no longer a file under the project root.
	 *
	 * @param list<string> $writtenIncluderRels
	 * @param bool $pruneUnattributed whether to remove a slice recording no includer too
	 * @return list<string>
	 */
	public function pruneDeletedIncluders(
		string $projectRoot,
		array $writtenIncluderRels,
		bool $pruneUnattributed
	): array
	{
		$written = [];
		foreach ($writtenIncluderRels as $rel) {
			$written[SliceClassName::forPath($rel) . '.php'] = true;
		}

		$pruned = [];
		$files = glob($this->storeDirPath . '/LatteSlice_*.php');
		foreach ($files === false ? [] : $files as $file) {
			$name = basename($file);
			if (isset($written[$name])) {
				continue;
			}

			$includerRel = self::recordedIncluder($file);
			if ($includerRel === null ? !$pruneUnattributed : is_file($projectRoot . '/' . $includerRel)) {
				continue;
			}

			FileSystem::delete($file);
			$pruned[] = $name;
		}

		if ($pruned !== []) {
			$this->loadedEntries = null;
		}

		sort($pruned, SORT_STRING);

		return $pruned;
	}

	/**
	 * Two sites with the same includer, line and target share the key, and the last capture overlays both.
	 */
	public static function key(string $includerRel, int $latteLine, string $rawTarget): string
	{
		return $includerRel . '#' . $latteLine . '#' . $rawTarget;
	}

	/**
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private function entries(): array
	{
		if ($this->loadedEntries === null) {
			$this->loadedEntries = self::loadAll($this->storeDirPath);
		}

		return $this->loadedEntries;
	}

	/**
	 * Creates the store directory and an empty slice for every includer without one, so a target's dependency on
	 * the slice exists before a capture changes it.
	 *
	 * @param list<string> $includerRels
	 */
	public static function bootstrap(string $storeDirPath, array $includerRels): void
	{
		FileSystem::createDir($storeDirPath);

		foreach ($includerRels as $rel) {
			$file = self::sliceFilePath($storeDirPath, $rel);
			if (is_file($file)) {
				continue;
			}

			self::writeContents($file, $rel, self::exportArray([], 0));
		}
	}

	/**
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $merged
	 */
	private static function writeSliceIfChanged(string $storeDirPath, string $rel, array $merged): bool
	{
		$exportedEntries = self::exportSlice($rel, $merged);
		if (self::isCurrent($storeDirPath, $rel, $exportedEntries)) {
			return false;
		}

		self::writeContents(self::sliceFilePath($storeDirPath, $rel), $rel, $exportedEntries);

		return true;
	}

	/**
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $merged
	 */
	private static function exportSlice(string $rel, array $merged): string
	{
		$prefix = $rel . '#';
		$sliceEntries = [];
		foreach ($merged as $key => $entry) {
			if (strncmp($key, $prefix, strlen($prefix)) === 0) {
				$sliceEntries[$key] = $entry;
			}
		}

		return self::exportArray($sliceEntries, 0);
	}

	private static function isCurrent(string $storeDirPath, string $rel, string $exportedEntries): bool
	{
		$file = self::sliceFilePath($storeDirPath, $rel);

		return is_file($file) && FileSystem::read($file) === self::sliceContents($rel, $exportedEntries);
	}

	private static function writeContents(string $file, string $includerRel, string $exportedEntries): void
	{
		$contents = self::sliceContents($includerRel, $exportedEntries);

		$tmp = $file . '.' . uniqid('', true) . '.tmp';
		FileSystem::write($tmp, $contents);
		FileSystem::rename($tmp, $file);
	}

	/**
	 * The slice file: its class is guarded, as one process includes the file once per store instance, and only the
	 * returned entries are read; `CAPTURES_HASH` serves PHPStan's exported-node diffing.
	 */
	private static function sliceContents(string $includerRel, string $exportedEntries): string
	{
		$className = SliceClassName::forPath($includerRel);
		$hash = sha1($exportedEntries);

		return "<?php declare(strict_types = 1);\n\n"
			. "if (!class_exists(\\{$className}::class, false)) {\n"
			. "\t/**\n"
			. "\t * @api\n"
			. "\t */\n"
			. "\tclass {$className}\n"
			. "\t{\n\n"
			. "\t\tpublic const INCLUDER = " . self::exportString($includerRel) . ";\n\n"
			. "\t\tpublic const CAPTURES_HASH = '{$hash}';\n\n"
			. "\t}\n"
			. "}\n\n"
			. "return {$exportedEntries};\n";
	}

	private static function sliceFilePath(string $storeDirPath, string $includerRel): string
	{
		return $storeDirPath . '/' . SliceClassName::forPath($includerRel) . '.php';
	}

	/**
	 * The `INCLUDER` header, else the includer of the first entry key; either counts only when the file name is the
	 * one that includer's slice gets.
	 */
	private static function recordedIncluder(string $file): ?string
	{
		if (preg_match(
			"~^\\t\\tpublic const INCLUDER = '((?:[^'\\\\]|\\\\.)*)';$~m",
			FileSystem::read($file),
			$match,
		) === 1) {
			$includerRel = strtr($match[1], ['\\\\' => '\\', "\\'" => "'"]);
		} else {
			$firstKey = array_key_first(self::loadOne($file));
			$includerRel = $firstKey !== null ? Strings::before($firstKey, '#') : null;
		}

		if (
			$includerRel === null
			|| $includerRel === ''
			|| basename($file) !== SliceClassName::forPath(
				$includerRel,
			) . '.php'
		) {
			return null;
		}

		return $includerRel;
	}

	/**
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $entries
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private static function matchingSlice(array $entries, string $includerRel, string $includerSha): array
	{
		$prefix = $includerRel . '#';
		$matched = [];
		foreach ($entries as $key => $entry) {
			if (strncmp($key, $prefix, strlen($prefix)) !== 0) {
				continue;
			}

			if ($entry['sha'] !== $includerSha) {
				continue;
			}

			$matched[$key] = $entry;
		}

		return $matched;
	}

	/**
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private static function loadAll(string $storeDirPath): array
	{
		if (!is_dir($storeDirPath)) {
			return [];
		}

		$entries = [];
		$files = glob($storeDirPath . '/LatteSlice_*.php');
		foreach ($files === false ? [] : $files as $file) {
			foreach (self::loadOne($file) as $key => $entry) {
				$entries[$key] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private static function loadOne(string $file): array
	{
		try {
			$data = include $file;
		} catch (Throwable $e) {
			return [];
		}

		if (!is_array($data)) {
			return [];
		}

		$entries = [];
		foreach ($data as $key => $entry) {
			if (is_string($key) && self::isValidEntry($entry)) {
				$entries[$key] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * @param mixed $entry
	 */
	private static function isValidEntry($entry): bool
	{
		if (!is_array($entry) || !isset($entry['sha'], $entry['vars'], $entry['args'])) {
			return false;
		}

		if (!is_string($entry['sha'])) {
			return false;
		}

		return self::isStringMap($entry['vars']) && self::isStringMap($entry['args']);
	}

	/**
	 * @param mixed $value
	 */
	private static function isStringMap($value): bool
	{
		if (!is_array($value)) {
			return false;
		}

		foreach ($value as $name => $type) {
			if (!is_string($name) || !is_string($type)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<mixed> $array
	 */
	private static function deepKsort(array &$array): void
	{
		ksort($array, SORT_STRING);
		foreach ($array as &$value) {
			if (is_array($value)) {
				self::deepKsort($value);
			}
		}
	}

	/**
	 * @param array<mixed> $array
	 */
	private static function exportArray(array $array, int $depth): string
	{
		if ($array === []) {
			return '[]';
		}

		$indent = str_repeat("\t", $depth + 1);
		$closingIndent = str_repeat("\t", $depth);

		$lines = [];
		foreach ($array as $key => $value) {
			$exportedValue = is_array($value)
				? self::exportArray($value, $depth + 1)
				: self::exportString((string) $value);
			$lines[] = $indent . self::exportString((string) $key) . ' => ' . $exportedValue . ',';
		}

		return "[\n" . implode("\n", $lines) . "\n" . $closingIndent . ']';
	}

	private static function exportString(string $value): string
	{
		return "'" . strtr($value, ['\\' => '\\\\', "'" => "\\'"]) . "'";
	}

}
