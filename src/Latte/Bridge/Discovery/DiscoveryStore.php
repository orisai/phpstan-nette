<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\DiscoveryClassName;
use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use Throwable;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function glob;
use function implode;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function ksort;
use function serialize;
use function sha1;
use function sort;
use function str_repeat;
use function strtr;
use function uniqid;
use function usort;
use const SORT_STRING;

/**
 * @phpstan-type DiscoveryRecord array{class: string, view: string|null, kind: string, certainty: string, binding?: string}
 */
final class DiscoveryStore
{

	/** A record binding the template to include sites of a component library's template, `binding` its edges. */
	public const KIND_BINDING = 'binding';

	/** A record of a template whose renderer sets a layout the discovery does not know. */
	public const KIND_OPEN_LAYOUT = 'openLayout';

	private const INDEX_FILE_NAME = 'class-index.php';

	private const ROOTS_FILE_NAME = 'rendered-roots.php';

	private const NO_RECORDS_SALT = 'norecords';

	private string $storeDirPath;

	/**
	 * Loaded on first use, never at construction: with discovery off, the store directory is never read.
	 *
	 * @var array<string, list<DiscoveryRecord>>|null
	 */
	private ?array $loadedEntries = null;

	/** @var list<string>|null */
	private ?array $loadedIndex = null;

	/** @var array<string, string>|null */
	private ?array $loadedRecordSalts = null;

	/** @var array<string, true>|false|null */
	private $loadedRoots = null;

	public function __construct(string $storeDirPath)
	{
		$this->storeDirPath = $storeDirPath;
	}

	/**
	 * @return list<DiscoveryRecord>
	 */
	public function recordsForTemplate(string $relPath): array
	{
		$records = [];
		foreach ($this->entries()[$relPath] ?? [] as $record) {
			if ($record['kind'] !== self::KIND_BINDING && $record['kind'] !== self::KIND_OPEN_LAYOUT) {
				$records[] = $record;
			}
		}

		return $records;
	}

	/**
	 * The records binding the template to include sites of a component library's templates.
	 *
	 * @return list<DiscoveryRecord>
	 */
	public function bindingsForTemplate(string $relPath): array
	{
		return $this->recordsOf($relPath, self::KIND_BINDING);
	}

	/**
	 * The records of the renderers setting a layout the discovery does not know.
	 *
	 * @return list<DiscoveryRecord>
	 */
	public function openLayoutsForTemplate(string $relPath): array
	{
		return $this->recordsOf($relPath, self::KIND_OPEN_LAYOUT);
	}

	/**
	 * @return list<DiscoveryRecord>
	 */
	private function recordsOf(string $relPath, string $kind): array
	{
		$records = [];
		foreach ($this->entries()[$relPath] ?? [] as $record) {
			if ($record['kind'] === $kind) {
				$records[] = $record;
			}
		}

		return $records;
	}

	/**
	 * @return list<string>
	 */
	public function allLinkedTemplates(): array
	{
		$linked = [];
		foreach ($this->entries() as $relPath => $records) {
			if ($records !== []) {
				$linked[] = $relPath;
			}
		}

		sort($linked, SORT_STRING);

		return $linked;
	}

	/**
	 * The classes the writer re-derives: every class whose facts carried a discovery, even one without records.
	 *
	 * @return list<string>
	 */
	public function linkedClasses(): array
	{
		if ($this->loadedIndex === null) {
			$universe = [];
			foreach (self::loadIndex($this->storeDirPath . '/' . self::INDEX_FILE_NAME) as $className) {
				$universe[$className] = true;
			}

			// Whatever the index says, else a corrupted index would make the writer empty the files of live records.
			foreach ($this->entries() as $records) {
				foreach ($records as $record) {
					$universe[$record['class']] = true;
				}
			}

			$universe = array_keys($universe);
			sort($universe, SORT_STRING);

			$this->loadedIndex = $universe;
		}

		return $this->loadedIndex;
	}

	/**
	 * @return array<string, true>|null the templates a renderer may render without a record, project-relative: an
	 *                                  existing candidate of a renderer, and every template of a directory a convention
	 *                                  candidate's name may be changed in; null for a store written without them
	 */
	public function renderedRoots(): ?array
	{
		if ($this->loadedRoots === null) {
			$roots = self::loadList($this->storeDirPath . '/' . self::ROOTS_FILE_NAME);
			$this->loadedRoots = $roots === null ? false : array_fill_keys($roots, true);
		}

		return $this->loadedRoots === false ? null : $this->loadedRoots;
	}

	/**
	 * Whether the template's store file exists, the condition for referencing its discovery class.
	 */
	public function hasTemplateFile(string $relPath): bool
	{
		return is_file(self::templateFilePath($this->storeDirPath, $relPath));
	}

	/**
	 * The compile-key salt of a compiled template class: a hash of its records, one shared salt for none.
	 */
	public function recordsSaltForTemplateClass(string $templateClassName): string
	{
		if ($this->loadedRecordSalts === null) {
			$salts = [];
			foreach ($this->entries() as $relPath => $records) {
				if ($records !== []) {
					$salts[TemplateClassName::forPath($relPath)] = sha1(serialize($records));
				}
			}

			$this->loadedRecordSalts = $salts;
		}

		return $this->loadedRecordSalts[$templateClassName] ?? self::NO_RECORDS_SALT;
	}

	/**
	 * @param array<string, list<DiscoveryRecord>> $recordsByTemplate
	 * @param list<string> $linkedClasses
	 * @param list<string> $materializeTemplateRels
	 * @param list<string> $renderedRoots
	 */
	public function replaceWith(
		array $recordsByTemplate,
		array $linkedClasses,
		array $materializeTemplateRels,
		array $renderedRoots = []
	): bool
	{
		$merged = [];
		foreach ($recordsByTemplate as $relPath => $records) {
			$records = self::canonicalRecords($records);
			if ($records !== []) {
				$merged[$relPath] = $records;
			}
		}

		// A template whose records vanished keeps an empty file: deleting it would break its cached self-reference.
		$targets = [];
		foreach (array_keys($this->entries()) as $relPath) {
			$targets[$relPath] = true;
		}

		foreach (array_keys($merged) as $relPath) {
			$targets[$relPath] = true;
		}

		foreach ($materializeTemplateRels as $relPath) {
			$targets[$relPath] = true;
		}

		ksort($targets, SORT_STRING);

		$changed = false;
		$entries = [];
		foreach (array_keys($targets) as $relPath) {
			$records = $merged[$relPath] ?? [];
			if (self::writeTemplateFileIfChanged($this->storeDirPath, $relPath, $records)) {
				$changed = true;
			}

			$entries[$relPath] = $records;
		}

		$index = [];
		foreach ($linkedClasses as $className) {
			$index[$className] = true;
		}

		$index = array_keys($index);
		sort($index, SORT_STRING);

		if (self::writeIndexIfChanged($this->storeDirPath, $index)) {
			$changed = true;
		}

		$roots = array_values(array_unique($renderedRoots));
		sort($roots, SORT_STRING);
		self::writeListIfChanged($this->storeDirPath . '/' . self::ROOTS_FILE_NAME, $roots);

		$this->loadedEntries = $entries;
		$this->loadedIndex = $index;
		$this->loadedRecordSalts = null;
		$this->loadedRoots = array_fill_keys($roots, true);

		return $changed;
	}

	/**
	 * Creates the empty store file of each template that has none, without a build.
	 *
	 * @param list<string> $templateRels
	 */
	public static function bootstrap(string $storeDirPath, array $templateRels): void
	{
		FileSystem::createDir($storeDirPath);

		foreach ($templateRels as $relPath) {
			if (is_file(self::templateFilePath($storeDirPath, $relPath))) {
				continue;
			}

			self::writeContents(
				self::templateFilePath($storeDirPath, $relPath),
				self::templateFileContents($relPath, []),
			);
		}

		$indexFile = $storeDirPath . '/' . self::INDEX_FILE_NAME;
		if (!is_file($indexFile)) {
			self::writeContents($indexFile, self::indexFileContents([]));
		}
	}

	/**
	 * @return array<string, list<DiscoveryRecord>>
	 */
	private function entries(): array
	{
		if ($this->loadedEntries === null) {
			$this->loadedEntries = self::loadAll($this->storeDirPath);
		}

		return $this->loadedEntries;
	}

	/**
	 * @param list<DiscoveryRecord> $records
	 */
	private static function writeTemplateFileIfChanged(string $storeDirPath, string $relPath, array $records): bool
	{
		$file = self::templateFilePath($storeDirPath, $relPath);
		$contents = self::templateFileContents($relPath, $records);

		if (is_file($file) && FileSystem::read($file) === $contents) {
			return false;
		}

		self::writeContents($file, $contents);

		return true;
	}

	/**
	 * @param list<string> $index
	 */
	private static function writeIndexIfChanged(string $storeDirPath, array $index): bool
	{
		$file = $storeDirPath . '/' . self::INDEX_FILE_NAME;
		$contents = self::indexFileContents($index);

		if (is_file($file) && FileSystem::read($file) === $contents) {
			return false;
		}

		self::writeContents($file, $contents);

		return true;
	}

	/**
	 * @param list<string> $list
	 */
	private static function writeListIfChanged(string $file, array $list): void
	{
		$contents = self::indexFileContents($list);
		if (!is_file($file) || FileSystem::read($file) !== $contents) {
			self::writeContents($file, $contents);
		}
	}

	private static function writeContents(string $file, string $contents): void
	{
		$tmp = $file . '.' . uniqid('', true) . '.tmp';
		FileSystem::write($tmp, $contents);
		FileSystem::rename($tmp, $file);
	}

	/**
	 * A template's store file: a class whose RECORDS_HASH changes with the records, so PHPStan re-analyses the template
	 * referencing it, and the records returned for loadAll().
	 *
	 * @param list<DiscoveryRecord> $records
	 */
	private static function templateFileContents(string $relPath, array $records): string
	{
		$className = DiscoveryClassName::forPath($relPath);
		$recordsExport = self::exportRecords($records, 1);
		$hash = sha1($recordsExport);

		return "<?php declare(strict_types = 1);\n\n"
			. "if (!class_exists(\\{$className}::class, false)) {\n"
			. "\t/**\n"
			. "\t * @api\n"
			. "\t */\n"
			. "\tclass {$className}\n"
			. "\t{\n\n"
			. "\t\tpublic const RECORDS_HASH = '{$hash}';\n\n"
			. "\t}\n"
			. "}\n\n"
			. "return [\n"
			. "\t'template' => " . self::exportString($relPath) . ",\n"
			. "\t'records' => {$recordsExport},\n"
			. "];\n";
	}

	/**
	 * @param list<string> $index
	 */
	private static function indexFileContents(array $index): string
	{
		$header = "<?php declare(strict_types = 1);\n\n";

		if ($index === []) {
			return $header . "return [];\n";
		}

		$lines = [];
		foreach ($index as $className) {
			$lines[] = "\t" . self::exportString($className) . ',';
		}

		return $header . "return [\n" . implode("\n", $lines) . "\n];\n";
	}

	private static function templateFilePath(string $storeDirPath, string $relPath): string
	{
		return $storeDirPath . '/' . DiscoveryClassName::forPath($relPath) . '.php';
	}

	/**
	 * The records ordered by class, view, kind and certainty, exact duplicates collapsed.
	 *
	 * @param list<DiscoveryRecord> $records
	 * @return list<DiscoveryRecord>
	 */
	private static function canonicalRecords(array $records): array
	{
		usort(
			$records,
			static fn (array $a, array $b): int => [$a['class'], $a['view'] ?? '', $a['kind'], $a['certainty'], $a['binding'] ?? '']
				<=> [$b['class'], $b['view'] ?? '', $b['kind'], $b['certainty'], $b['binding'] ?? ''],
		);

		$deduplicated = [];
		$previous = null;
		foreach ($records as $record) {
			if ($record === $previous) {
				continue;
			}

			$deduplicated[] = $record;
			$previous = $record;
		}

		return $deduplicated;
	}

	/**
	 * @param list<DiscoveryRecord> $records
	 */
	private static function exportRecords(array $records, int $depth): string
	{
		if ($records === []) {
			return '[]';
		}

		$recordIndent = str_repeat("\t", $depth + 1);
		$fieldIndent = str_repeat("\t", $depth + 2);
		$closingIndent = str_repeat("\t", $depth);

		$lines = [];
		foreach ($records as $record) {
			$lines[] = $recordIndent . '[';
			foreach (['class', 'view', 'kind', 'certainty'] as $field) {
				$value = $record[$field];
				$lines[] = $fieldIndent . self::exportString($field) . ' => '
					. ($value === null ? 'null' : self::exportString($value)) . ',';
			}

			if (isset($record['binding'])) {
				$lines[] = $fieldIndent . self::exportString('binding') . ' => ' . self::exportString(
					$record['binding'],
				) . ',';
			}

			$lines[] = $recordIndent . '],';
		}

		return "[\n" . implode("\n", $lines) . "\n" . $closingIndent . ']';
	}

	private static function exportString(string $value): string
	{
		return "'" . strtr($value, ['\\' => '\\\\', "'" => "\\'"]) . "'";
	}

	/**
	 * @return array<string, list<DiscoveryRecord>>
	 */
	private static function loadAll(string $storeDirPath): array
	{
		if (!is_dir($storeDirPath)) {
			return [];
		}

		$entries = [];
		$files = glob($storeDirPath . '/LatteDiscovery_*.php');
		foreach ($files === false ? [] : $files as $file) {
			$loaded = self::loadOne($file);
			if ($loaded !== null) {
				$entries[$loaded['template']] = $loaded['records'];
			}
		}

		return $entries;
	}

	/**
	 * @return array{template: string, records: list<DiscoveryRecord>}|null
	 */
	private static function loadOne(string $file): ?array
	{
		try {
			$data = include $file;
		} catch (Throwable $e) {
			return null;
		}

		if (!is_array($data) || !is_string($data['template'] ?? null) || !is_array($data['records'] ?? null)) {
			return null;
		}

		$records = [];
		foreach ($data['records'] as $record) {
			if (!self::isValidRecord($record)) {
				return null;
			}

			$records[] = $record;
		}

		return ['template' => $data['template'], 'records' => self::canonicalRecords($records)];
	}

	/**
	 * @param mixed $record
	 * @phpstan-assert-if-true DiscoveryRecord $record
	 */
	private static function isValidRecord($record): bool
	{
		if (!is_array($record) || !array_key_exists('view', $record)) {
			return false;
		}

		if (!is_string($record['class'] ?? null) || !is_string($record['kind'] ?? null)) {
			return false;
		}

		if (!is_string($record['certainty'] ?? null)) {
			return false;
		}

		if (array_key_exists('binding', $record) && !is_string($record['binding'])) {
			return false;
		}

		return $record['view'] === null || is_string($record['view']);
	}

	/**
	 * @return list<string>|null null for a file that does not exist or does not hold a list
	 */
	private static function loadList(string $file): ?array
	{
		if (!is_file($file)) {
			return null;
		}

		try {
			$data = include $file;
		} catch (Throwable $e) { // @codeCoverageIgnore a corrupt or hand-edited store file
			return null; // @codeCoverageIgnore a corrupt or hand-edited store file
		}

		if (!is_array($data)) {
			return null; // @codeCoverageIgnore a corrupt or hand-edited store file
		}

		$list = [];
		foreach ($data as $item) {
			if (!is_string($item)) {
				return null; // @codeCoverageIgnore a corrupt or hand-edited store file
			}

			$list[] = $item;
		}

		return $list;
	}

	/**
	 * @return list<string>
	 */
	private static function loadIndex(string $file): array
	{
		if (!is_file($file)) {
			return [];
		}

		try {
			$data = include $file;
		} catch (Throwable $e) {
			return [];
		}

		if (!is_array($data)) {
			return [];
		}

		// A malformed entry is skipped, never the whole index.
		$index = [];
		foreach ($data as $className) {
			if (!is_string($className)) {
				continue;
			}

			$index[] = $className;
		}

		sort($index, SORT_STRING);

		return $index;
	}

}
