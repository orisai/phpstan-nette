<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use JsonException;
use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PhpParser\Node;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_diff_key;
use function base64_decode;
use function base64_encode;
use function count;
use function is_array;
use function json_decode;
use function json_encode;
use function serialize;
use function sort;
use function substr;
use function unserialize;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Every first-party write that may add a child to a container, and every call handing a value that may be an object to
 * other code, as plain facts per file read from the syntax, kept in one cache entry under each file's content hash.
 *
 * @phpstan-type Entry array{string, list<Declaration>, string}
 * @phpstan-type Run array{string|null, string, list<array{ComponentAdd::ADD|ComponentAdd::HAND, list<list<string>>, list<string>, list<string>, int, array<int|string, list<string>>, string|null, 7?: list<string>}>}
 * @phpstan-import-type AddData from ComponentAdd
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
final class ComponentAddIndex implements AddFacts
{

	public const FORMAT_VERSION = 20;

	private const CACHE_KEY = 'orisai-nette-component-add-facts';

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private ?ReplacedBodies $models;

	/** @var array<string, array<Node>>|null */
	private ?array $modelAsts = null;

	private Cache $cache;

	private ?string $identity = null;

	private ?PhpVersion $phpVersion;

	private ?string $codeVersion;

	private ?PhpstanConfigSalt $configSalt;

	private FileHashes $fileHashes;

	/** @var array<string, Entry>|null */
	private ?array $stored = null;

	/** @var array<string, Entry>|null */
	private ?array $entries = null;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(
		array $paths,
		FileFinder $fileFinder,
		Parser $parser,
		Cache $cache,
		?PhpVersion $phpVersion = null,
		?ReplacedBodies $models = null,
		?string $codeVersion = null,
		?PhpstanConfigSalt $configSalt = null,
		?FileHashes $fileHashes = null
	)
	{
		$this->paths = $paths;
		$this->fileFinder = $fileFinder;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->models = $models;
		$this->phpVersion = $phpVersion;
		$this->codeVersion = $codeVersion;
		$this->configSalt = $configSalt;
		$this->fileHashes = $fileHashes ?? new FileHashes();
	}

	/**
	 * What else than a file's content its facts depend on: the parser's PHP version and the configuration's salt, which
	 * holds what of PHP's own functions a reflection reads (which write by reference).
	 */
	public static function runtime(?PhpVersion $phpVersion, ?PhpstanConfigSalt $configSalt): string
	{
		return ($phpVersion === null ? '' : $phpVersion->getVersionId()) . '|'
			. ($configSalt === null ? '' : $configSalt->get());
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION . '|'
			. ($this->codeVersion ?? ComponentTracingCodeVersion::get()) . '|'
			. self::runtime($this->phpVersion, $this->configSalt)
			. ($this->models === null ? '' : '|' . $this->models->digest());
	}

	/**
	 * The classes, interfaces and traits the first-party files declare.
	 *
	 * @return list<Declaration>
	 */
	public function declarations(): array
	{
		$declarations = [];
		foreach ($this->entries() as [, $fileDeclarations]) {
			foreach ($fileDeclarations as $declaration) {
				$declarations[] = $declaration;
			}
		}

		return $declarations;
	}

	public function declarationsByFile(): array
	{
		$declarations = [];
		foreach ($this->entries() as $file => [, $fileDeclarations]) {
			if ($fileDeclarations !== []) {
				$declarations[$file] = $fileDeclarations;
			}
		}

		return $declarations;
	}

	/**
	 * The facts of each file holding any, encoded (decode()).
	 *
	 * @return array<string, string>
	 */
	public function encodedFacts(): array
	{
		$facts = [];
		foreach ($this->entries() as $file => [, , $encoded]) {
			if ($encoded !== '') {
				$facts[$file] = $encoded;
			}
		}

		return $facts;
	}

	public function sitesOf(string $file): ?array
	{
		return null;
	}

	public function typeAt(string $file, string $key): ?array
	{
		return null; // @codeCoverageIgnore asked only of facts a worker resolved, none here
	}

	public function resolvedOf(string $file): ?array
	{
		return null;
	}

	public function profile(string $className): ?array
	{
		return null; // @codeCoverageIgnore asked only of facts a worker resolved, none here
	}

	public function pendingProfile(string $className): ?array
	{
		return null;
	}

	public function methodSummary(string $className, string $method): ?array
	{
		return null; // @codeCoverageIgnore asked only of facts a worker resolved, none here
	}

	/** @codeCoverageIgnore asked only of a class a worker profiled, none here */
	public function subclassCandidates(): array
	{
		$candidates = [];
		foreach ($this->declarations() as [$kind, $name]) {
			if ($kind === DeclaredHierarchy::CLASS_) {
				$candidates[] = [$name, null];
			}
		}

		return $candidates;
	}

	public function fluentOverrides(): array
	{
		$overrides = [];
		foreach ($this->declarations() as [$kind, $name]) {
			if ($kind === DeclaredHierarchy::CLASS_) {
				$overrides[] = [$name, null];
			}
		}

		return $overrides;
	}

	/**
	 * The entry of every first-party file in the order of their paths, read on demand and kept for later runs.
	 *
	 * @param array<string, mixed> $given
	 * @return array<string, Entry|null> null for a file given
	 */
	public function entriesExcept(array $given): array
	{
		$files = $this->files();
		$entries = [];
		foreach ($files as $file) {
			$entries[$file] = null;
		}

		if (array_diff_key($entries, $given) === []) {
			return $entries;
		}

		$entries = [];
		$stored = $this->stored();
		$kept = [];
		foreach ($files as $file) {
			if (isset($given[$file])) {
				$entries[$file] = null;
				if (isset($stored[$file])) {
					$kept[$file] = $stored[$file];
				}

				continue;
			}

			$entry = $this->entryOf($file);
			if ($entry !== null) {
				$entries[$file] = $entry;
				$kept[$file] = $entry;
			}
		}

		if ($kept !== $stored) {
			$this->cache->save(self::CACHE_KEY, $this->identity(), $kept);
		}

		$this->stored = null;

		return $entries;
	}

	public function traitResolutionsOf(string $file, string $key): array
	{
		return []; // @codeCoverageIgnore asked only of facts a worker resolved, none here
	}

	public function arguments(): array
	{
		return [];
	}

	public function instances(): Instances
	{
		return Instances::incomplete();
	}

	/**
	 * Whether the given files are every first-party file.
	 *
	 * @param array<string, mixed> $given
	 */
	public function covers(array $given): bool
	{
		foreach ($this->files() as $file) {
			if (!isset($given[$file])) {
				return false;
			}
		}

		return true;
	}

	/** Forgets the facts read in this process. */
	public function release(): void
	{
		$this->stored = null;
		$this->entries = null;
	}

	/**
	 * @return array<string, Entry>
	 */
	private function entries(): array
	{
		if ($this->entries === null) {
			$entries = [];
			foreach ($this->files() as $file) {
				$entry = $this->entryOf($file);
				if ($entry !== null) {
					$entries[$file] = $entry;
				}
			}

			$this->store($entries);
			$this->entries = $entries;
			$this->stored = null;
		}

		return $this->entries;
	}

	/** The name the facts of a file are kept under, of either name PHPStan gives it. */
	public function nameOf(string $file): string
	{
		return $this->fileHashes->getReplacement()->toAnalysed($file);
	}

	/**
	 * @return list<string>
	 */
	private function files(): array
	{
		$files = $this->fileHashes->getReplacement()->analysedFiles(
			$this->fileFinder->findFiles($this->paths)->getFiles(),
		);
		sort($files);
		foreach ($this->modelAsts() as $file => $_) {
			$files[] = $file;
		}

		return $files;
	}

	/**
	 * @return array<string, array<Node>>
	 */
	private function modelAsts(): array
	{
		return $this->modelAsts ??= $this->models === null ? [] : $this->models->firstPartyModels($this->paths);
	}

	/**
	 * @param array<string, Entry> $entries
	 */
	private function store(array $entries): void
	{
		if ($entries !== $this->stored()) {
			$this->cache->save(self::CACHE_KEY, $this->identity(), $entries);
		}
	}

	/**
	 * @return Entry|null
	 */
	private function entryOf(string $file): ?array
	{
		$hash = $this->fileHashes->of($file);
		if ($hash === '') {
			return null; // @codeCoverageIgnore a listed file deleted or unreadable before it is hashed
		}

		$stored = $this->stored()[$file] ?? null;
		if ($stored !== null && $stored[0] === $hash) {
			return $stored;
		}

		$model = $this->modelAsts()[$file] ?? null;
		if ($model !== null) {
			[$adds] = (new ComponentAddExtractor())->extract($model);

			return [$hash, [], $adds === [] ? '' : self::encode($adds)];
		}

		[$adds, $declarations] = (new ComponentAddExtractor($this->models === null ? [] : $this->models->replaced()))
			->extract($this->parse($file));

		return [$hash, $declarations, $adds === [] ? '' : self::encode($adds)];
	}

	/**
	 * @return array<string, Entry>
	 */
	private function stored(): array
	{
		if ($this->stored === null) {
			$stored = $this->cache->load(self::CACHE_KEY, $this->identity());
			/** @var array<string, Entry> $entries */
			$entries = is_array($stored) ? $stored : [];
			$this->stored = $entries;
		}

		return $this->stored;
	}

	/**
	 * A file's facts as JSON, each run of facts of one class and member under one head; a file spelling a name that is
	 * not valid UTF-8 serialised.
	 *
	 * @param list<AddData> $adds
	 */
	public static function encode(array $adds): string
	{
		$runs = [];
		$last = -1;
		foreach ($adds as $add) {
			if ($last < 0 || $runs[$last][0] !== $add[1] || $runs[$last][1] !== $add[2]) {
				$runs[] = [$add[1], $add[2], []];
				$last = count($runs) - 1;
			}

			$runs[$last][2][] = $add[9] === []
				? [$add[0], $add[3], $add[4], $add[5], $add[6], $add[7], $add[8]]
				: [$add[0], $add[3], $add[4], $add[5], $add[6], $add[7], $add[8], $add[9]];
		}

		try {
			return json_encode($runs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// A name that is not valid UTF-8, which PHPStan's transport from a worker does not survive.
			return 'b' . base64_encode(serialize($adds));
		}
	}

	/**
	 * @return list<AddData>
	 */
	public static function decode(string $facts): array
	{
		if ($facts[0] !== '[') {
			/** @var list<AddData> $adds */
			$adds = unserialize((string) base64_decode(substr($facts, 1), true));

			return $adds;
		}

		/** @var list<Run> $runs */
		$runs = json_decode($facts, true, 512, JSON_THROW_ON_ERROR);
		$adds = [];
		foreach ($runs as [$class, $member, $runAdds]) {
			foreach ($runAdds as $add) {
				[$kind, $origins, $name, $callee, $position, $arguments, $argumentName] = $add;
				$adds[] = [$kind, $class, $member, $origins, $name, $callee, $position, $arguments, $argumentName, $add[7] ?? []];
			}
		}

		return $adds;
	}

	/**
	 * @return array<Node>
	 */
	private function parse(string $file): array
	{
		try {
			return $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return [];
		}
	}

}
