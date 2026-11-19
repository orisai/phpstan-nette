<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use Closure;
use Latte\Macros\MacroSet;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use Throwable;
use function array_keys;
use function get_class;
use function implode;
use function is_array;
use function is_object;
use function is_string;
use function ksort;
use function sha1;
use function sha1_file;
use function strtolower;
use const SORT_STRING;

final class HarvestedCustoms
{

	/** @var array<string, callable(mixed...): mixed> */
	private array $filters;

	/** @var array<string, callable(mixed...): mixed> */
	private array $functions;

	// Binding shape: a harvested macro provider is usually a MacroSet (the
	// documented, common case - every vendor macro install() creates one) but Latte's Macro
	// interface allows any object, so the wider `object` arm stays even though it makes the union
	// non-normalized.
	/** @var array<int, MacroSet|object> */
	private array $macroSets;

	/** @var array<string, class-string> */
	private array $macroClassesByName;

	/** @var array<string, string> */
	private array $filterOriginalNames;

	/** @var array<string, string> */
	private array $functionOriginalNames;

	// Latte 3 only: the engine's extensions in registration order, its feature flags as the engine
	// stores them (3.0 keys by the Feature constant's value, 3.1 by the enum case name) and its
	// providers' value types. Empty for a Latte 2 harvest, which keeps its salt unchanged.
	/** @var list<object> */
	private array $extensions;

	/** @var array<string, bool> */
	private array $features;

	/** @var array<string, string> */
	private array $engineSettings;

	/** @var array<string, string> */
	private array $providerTypes;

	// The salt walk's findings (ExtensionSourceSalt); the per-class sources it produced only reach the
	// salt, where a class without one is identified by its declaring file.
	/** @var list<string> */
	private array $sourceNotes;

	/** @var list<string> */
	private array $sourceProblems;

	/** @var array<string, string> */
	private array $extensionSources;

	private ?FilterLoaderProbe $filterLoaders;

	// The loader answers for the filter names the analysed templates use (withLoaderFilters()),
	// keyed by the name as written; they reach the salt with their declaring file's hash.
	/** @var array<string, callable(mixed...): mixed> */
	private array $loaderFilters;

	private ?string $unaskedFilterLoaders;

	private string $saltHash;

	/**
	 * @param array<string, callable(mixed...): mixed> $filters
	 * @param array<string, callable(mixed...): mixed> $functions
	 * @param array<int, MacroSet|object> $macroSets
	 * @param array<string, class-string> $macroClassesByName
	 * @param array<string, string> $filterOriginalNames
	 * @param array<string, string> $functionOriginalNames
	 * @param list<object> $extensions
	 * @param array<string, bool> $features
	 * @param array<string, string> $providerTypes
	 * @param array<string, string> $extensionSources
	 * @param list<string> $sourceNotes
	 * @param list<string> $sourceProblems
	 * @param array<string, callable(mixed...): mixed> $loaderFilters
	 * @param array<string, string> $engineSettings
	 */
	public function __construct(
		array $filters,
		array $functions,
		array $macroSets,
		array $macroClassesByName,
		array $filterOriginalNames,
		array $functionOriginalNames,
		array $extensions = [],
		array $features = [],
		array $providerTypes = [],
		array $extensionSources = [],
		array $sourceNotes = [],
		array $sourceProblems = [],
		?FilterLoaderProbe $filterLoaders = null,
		array $loaderFilters = [],
		?string $unaskedFilterLoaders = null,
		array $engineSettings = []
	)
	{
		ksort($engineSettings, SORT_STRING);
		$this->engineSettings = $engineSettings;
		$this->filters = $filters;
		$this->functions = $functions;
		$this->macroSets = $macroSets;
		$this->macroClassesByName = $macroClassesByName;
		$this->filterOriginalNames = $filterOriginalNames;
		$this->functionOriginalNames = $functionOriginalNames;
		$this->extensions = $extensions;
		$this->features = $features;
		$this->providerTypes = $providerTypes;
		$this->sourceNotes = $sourceNotes;
		$this->sourceProblems = $sourceProblems;
		$this->extensionSources = $extensionSources;
		$this->filterLoaders = $filterLoaders;
		$this->loaderFilters = $loaderFilters;
		$this->unaskedFilterLoaders = $unaskedFilterLoaders;
		$this->saltHash = self::computeSaltHash(
			$filters,
			$functions,
			$macroClassesByName,
			$filterOriginalNames,
			$functionOriginalNames,
			$extensions,
			$features,
			$providerTypes,
			$extensionSources,
			$loaderFilters,
			$unaskedFilterLoaders,
			$this->engineSettings,
		);
	}

	public static function empty(): self
	{
		return new self([], [], [], [], [], []);
	}

	// A Latte 3 engine's tags live on its extensions: $tagClassesByName maps every name the parser
	// accepts - including the n:, n:inner- and n:tag- attributes Latte derives from a generator
	// tag parser - to the extension class that wins it.

	/**
	 * @param array<string, callable(mixed...): mixed> $filters
	 * @param array<string, callable(mixed...): mixed> $functions
	 * @param list<object> $extensions
	 * @param array<string, class-string> $tagClassesByName
	 * @param array<string, string> $filterOriginalNames
	 * @param array<string, string> $functionOriginalNames
	 * @param array<string, bool> $features
	 * @param array<string, string> $providerTypes
	 */
	public static function fromExtensions(
		array $filters,
		array $functions,
		array $extensions,
		array $tagClassesByName,
		array $filterOriginalNames,
		array $functionOriginalNames,
		array $features,
		array $providerTypes
	): self
	{
		return new self(
			$filters,
			$functions,
			[],
			$tagClassesByName,
			$filterOriginalNames,
			$functionOriginalNames,
			$extensions,
			$features,
			$providerTypes,
		);
	}

	public function withExtensionSources(ExtensionSourceSalt $sourceSalt): self
	{
		$sources = [];
		$notes = [];
		$problems = [];
		foreach ($this->extensions as $extension) {
			$class = get_class($extension);
			if (isset($sources[$class])) {
				continue;
			}

			$source = $sourceSalt->describe($class);
			$sources[$class] = $source['salt'];
			if ($source['shallow']) {
				$notes[] = "extension $class is salted shallowly (only its own directory's PHP files) - declare "
					. 'extensions in a directory of their own, below the project root';
			}

			foreach ($source['unreadable'] as $directory) {
				$problems[] = "directory $directory under extension $class is unreadable";
			}
		}

		return new self(
			$this->filters,
			$this->functions,
			$this->macroSets,
			$this->macroClassesByName,
			$this->filterOriginalNames,
			$this->functionOriginalNames,
			$this->extensions,
			$this->features,
			$this->providerTypes,
			$sources,
			$notes,
			$problems,
			$this->filterLoaders,
			$this->loaderFilters,
			$this->unaskedFilterLoaders,
			$this->engineSettings,
		);
	}

	public function withFilterLoaders(?FilterLoaderProbe $filterLoaders): self
	{
		if ($filterLoaders === null) {
			return $this;
		}

		return new self(
			$this->filters,
			$this->functions,
			$this->macroSets,
			$this->macroClassesByName,
			$this->filterOriginalNames,
			$this->functionOriginalNames,
			$this->extensions,
			$this->features,
			$this->providerTypes,
			$this->extensionSources,
			$this->sourceNotes,
			$this->sourceProblems,
			$filterLoaders,
			$this->loaderFilters,
			$this->unaskedFilterLoaders,
			$this->engineSettings,
		);
	}

	/**
	 * @param list<string> $writtenNames
	 */
	public function withLoaderFilters(array $writtenNames): self
	{
		$filterLoaders = $this->filterLoaders;
		if ($filterLoaders === null) {
			return $this;
		}

		$static = [];
		foreach (array_keys($this->filters) as $name) {
			$static[strtolower($name)] = true;
		}

		$loaderFilters = [];
		foreach ($writtenNames as $writtenName) {
			if (isset($static[strtolower($writtenName)])) {
				continue;
			}

			$callable = $filterLoaders->resolve($writtenName);
			if ($callable !== null) {
				$loaderFilters[$writtenName] = $callable;
			}
		}

		ksort($loaderFilters, SORT_STRING);

		return new self(
			$this->filters,
			$this->functions,
			$this->macroSets,
			$this->macroClassesByName,
			$this->filterOriginalNames,
			$this->functionOriginalNames,
			$this->extensions,
			$this->features,
			$this->providerTypes,
			$this->extensionSources,
			$this->sourceNotes,
			$this->sourceProblems,
			$filterLoaders,
			$loaderFilters,
			$this->unaskedFilterLoaders,
			$this->engineSettings,
		);
	}

	public function withoutFilterLoaders(string $reason): self
	{
		return new self(
			$this->filters,
			$this->functions,
			$this->macroSets,
			$this->macroClassesByName,
			$this->filterOriginalNames,
			$this->functionOriginalNames,
			$this->extensions,
			$this->features,
			$this->providerTypes,
			$this->extensionSources,
			$this->sourceNotes,
			$this->sourceProblems,
			null,
			[],
			$reason,
			$this->engineSettings,
		);
	}

	public function getUnaskedFilterLoaders(): ?string
	{
		return $this->unaskedFilterLoaders;
	}

	public function getFilterLoaders(): ?FilterLoaderProbe
	{
		return $this->filterLoaders;
	}

	/**
	 * @return array<string, callable(mixed...): mixed>
	 */
	public function getLoaderFilters(): array
	{
		return $this->loaderFilters;
	}

	/**
	 * @return list<string>
	 */
	public function getSourceNotes(): array
	{
		return $this->sourceNotes;
	}

	/**
	 * @return list<string>
	 */
	public function getSourceProblems(): array
	{
		return $this->sourceProblems;
	}

	public function isExtensionHarvest(): bool
	{
		return $this->extensions !== [];
	}

	/**
	 * @return list<object>
	 */
	public function getExtensions(): array
	{
		return $this->extensions;
	}

	/**
	 * @return array<string, bool>
	 */
	public function getFeatures(): array
	{
		return $this->features;
	}

	/**
	 * @return array<string, string>
	 */
	public function getProviderTypes(): array
	{
		return $this->providerTypes;
	}

	/**
	 * @return array<string, callable(mixed...): mixed>
	 */
	public function getFilters(): array
	{
		return $this->filters;
	}

	/**
	 * @return array<string, callable(mixed...): mixed>
	 */
	public function getFunctions(): array
	{
		return $this->functions;
	}

	/**
	 * @return array<int, MacroSet|object>
	 */
	public function getMacroSets(): array
	{
		return $this->macroSets;
	}

	/**
	 * @return list<string>
	 */
	public function getMacroNames(): array
	{
		return array_keys($this->macroClassesByName);
	}

	/**
	 * @return array<string, string>
	 */
	public function getFilterOriginalNames(): array
	{
		return $this->filterOriginalNames;
	}

	/**
	 * @return array<string, string>
	 */
	public function getFunctionOriginalNames(): array
	{
		return $this->functionOriginalNames;
	}

	// Engine::setContentType() and setSyntax() of the harvested engine (Latte 3): what a template compiles under unless
	// its own {contentType} or {syntax} changes it.

	/**
	 * @param array<string, string> $settings
	 */
	public function withEngineSettings(array $settings): self
	{
		return new self(
			$this->filters,
			$this->functions,
			$this->macroSets,
			$this->macroClassesByName,
			$this->filterOriginalNames,
			$this->functionOriginalNames,
			$this->extensions,
			$this->features,
			$this->providerTypes,
			$this->extensionSources,
			$this->sourceNotes,
			$this->sourceProblems,
			$this->filterLoaders,
			$this->loaderFilters,
			$this->unaskedFilterLoaders,
			$settings,
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function getEngineSettings(): array
	{
		return $this->engineSettings;
	}

	public function getSaltHash(): string
	{
		return $this->saltHash;
	}

	/**
	 * @param array<string, callable(mixed...): mixed> $filters
	 * @param array<string, callable(mixed...): mixed> $functions
	 * @param array<string, class-string> $macroClassesByName
	 * @param array<string, string> $filterOriginalNames
	 * @param array<string, string> $functionOriginalNames
	 * @param list<object> $extensions
	 * @param array<string, bool> $features
	 * @param array<string, string> $providerTypes
	 * @param array<string, string> $extensionSources
	 * @param array<string, callable(mixed...): mixed> $loaderFilters
	 * @param array<string, string> $engineSettings
	 */
	private static function computeSaltHash(
		array $filters,
		array $functions,
		array $macroClassesByName,
		array $filterOriginalNames,
		array $functionOriginalNames,
		array $extensions,
		array $features,
		array $providerTypes,
		array $extensionSources,
		array $loaderFilters,
		?string $unaskedFilterLoaders,
		array $engineSettings
	): string
	{
		$lines = self::canonicalCallableLines('filter', $filters);

		foreach (self::canonicalCallableLines('function', $functions) as $line) {
			$lines[] = $line;
		}

		foreach (self::canonicalMacroLines($macroClassesByName) as $line) {
			$lines[] = $line;
		}

		foreach (self::canonicalOriginalNameLines('filterOrig', $filterOriginalNames) as $line) {
			$lines[] = $line;
		}

		foreach (self::canonicalOriginalNameLines('functionOrig', $functionOriginalNames) as $line) {
			$lines[] = $line;
		}

		foreach ($extensions as $index => $extension) {
			$class = get_class($extension);
			$lines[] = "extension\x1f" . $index . "\x1f" . $class . "\x1f"
				. ($extensionSources[$class] ?? self::describeMacroClass($class));
		}

		ksort($features, SORT_STRING);
		foreach ($features as $feature => $enabled) {
			$lines[] = "feature\x1f" . $feature . "\x1f" . ($enabled ? '1' : '0');
		}

		foreach (self::canonicalOriginalNameLines('provider', $providerTypes) as $line) {
			$lines[] = $line;
		}

		foreach ($loaderFilters as $name => $callable) {
			$lines[] = "loaderFilter\x1f" . $name . "\x1f" . self::describeCallable($callable) . "\x1f"
				. self::describeCallableSource($callable);
		}

		if ($unaskedFilterLoaders !== null) {
			$lines[] = "unaskedFilterLoaders\x1f" . $unaskedFilterLoaders;
		}

		foreach ($engineSettings as $setting => $value) {
			$lines[] = "engine\x1f" . $setting . "\x1f" . $value;
		}

		return sha1(implode("\n", $lines));
	}

	// Name alone is too weak: macro-provider packages sit outside LatteCodeVersion's tracked
	// composer slice, so a same-name macro CODE change (a class swap, an edited install()/
	// nodeOpened() body) must show up here instead - class identity plus a content hash of its
	// declaring file, mirroring describeCallable()'s closure descriptor. One file read per unique
	// class: several tag names commonly share one MacroSet.

	/**
	 * @param array<string, class-string> $macroClassesByName
	 * @return list<string>
	 */
	private static function canonicalMacroLines(array $macroClassesByName): array
	{
		ksort($macroClassesByName, SORT_STRING);

		$fileHashes = [];
		$lines = [];
		foreach ($macroClassesByName as $name => $class) {
			if (!isset($fileHashes[$class])) {
				$fileHashes[$class] = self::describeMacroClass($class);
			}

			$lines[] = "macro\x1f" . $name . "\x1f" . $class . "\x1f" . $fileHashes[$class];
		}

		return $lines;
	}

	/**
	 * @param class-string $class
	 */
	private static function describeMacroClass(string $class): string
	{
		try {
			$fileName = (new ReflectionClass($class))->getFileName();
		} catch (ReflectionException $e) {
			return 'unreflectable';
		}

		if ($fileName === false) {
			return 'internal';
		}

		$hash = sha1_file($fileName);

		return $hash !== false ? $hash : 'unreadable';
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 */
	private static function describeCallableSource(callable $callable): string
	{
		try {
			$fileName = (new ReflectionFunction(Closure::fromCallable($callable)))->getFileName();
		} catch (Throwable $e) {
			return 'unreflectable';
		}

		if ($fileName === false) {
			return 'internal';
		}

		$hash = sha1_file($fileName);

		return $hash !== false ? $hash : 'unreadable';
	}

	/**
	 * @param array<string, string> $originalNames
	 * @return list<string>
	 */
	private static function canonicalOriginalNameLines(string $kind, array $originalNames): array
	{
		ksort($originalNames, SORT_STRING);

		$lines = [];
		foreach ($originalNames as $lower => $orig) {
			$lines[] = $kind . "\x1f" . $lower . "\x1f" . $orig;
		}

		return $lines;
	}

	/**
	 * @param array<string, callable(mixed...): mixed> $callables
	 * @return list<string>
	 */
	private static function canonicalCallableLines(string $kind, array $callables): array
	{
		ksort($callables, SORT_STRING);

		$lines = [];
		foreach ($callables as $name => $callable) {
			$lines[] = $kind . "\x1f" . $name . "\x1f" . self::describeCallable($callable);
		}

		return $lines;
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 */
	private static function describeCallable(callable $callable): string
	{
		if (is_array($callable)) {
			[$objectOrClass, $method] = $callable;

			return (is_object($objectOrClass) ? get_class($objectOrClass) : $objectOrClass) . '::' . $method;
		}

		if (is_string($callable)) {
			return $callable;
		}

		if ($callable instanceof Closure) {
			// File+line is the canonical identity: it's a stable descriptor across two harvests of
			// the same source, and a body-only edit still shows up through this same closure's file
			// changing - which the harvest's other invalidation inputs (container file hash,
			// composer.lock) already cover independently of this salt.
			$reflection = new ReflectionFunction($callable);
			$fileName = $reflection->getFileName();

			return 'closure:' . ($fileName !== false ? $fileName : '?') . ':' . $reflection->getStartLine() . '-' . $reflection->getEndLine();
		}

		if (is_object($callable)) {
			return get_class($callable) . '::__invoke';
		}

		return 'unknown';
	}

}
