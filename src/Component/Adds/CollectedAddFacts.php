<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Tree\ComponentArgumentCollector;
use OriPhpstan\Nette\Component\Tree\ComponentRemovals;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Support\SentText;
use PHPStan\Node\CollectedDataNode;
use function array_fill_keys;
use function in_array;
use function is_array;
use function strtolower;
use function usort;

/**
 * The facts of the files the run analysed as their workers collected them, typed, and those of every other first-party
 * file from the syntactic index, read on demand.
 *
 * @phpstan-type TraitResolutions array<string, array<string, Resolved>>
 * @phpstan-type Subclasses array<string, SubclassProfile>
 * @phpstan-type Fluent array<string, FluentOverrides>
 * @phpstan-import-type Declaration from DeclaredHierarchy
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type Resolved from ComponentAdds
 * @phpstan-import-type MethodSummary from ComponentAdds
 * @phpstan-import-type PendingProfile from ComponentAdds
 * @phpstan-import-type SubclassProfile from ComponentAdds
 * @phpstan-import-type FluentOverrides from ComponentAdds
 * @phpstan-import-type InstanceFacts from TypedAddsCollector
 * @phpstan-import-type Argument from ComponentRemovals
 */
final class CollectedAddFacts implements AddFacts
{

	private ComponentAddIndex $index;

	/** @var array<string, array{string, list<Declaration>, list<list<list<string>>>}> */
	private array $collected = [];

	/** @var array<string, list<Resolved|null>> */
	private array $resolved = [];

	/** @var array<string, array<string, SubclassProfile>> */
	private array $subclasses = [];

	/** @var array<string, array<string, FluentOverrides>> */
	private array $fluent = [];

	/** @var array<string, array<string, list<Resolved>>> */
	private array $traitResolutions = [];

	/** @var array<string, Profile> */
	private array $profiles = [];

	/** @var array<string, PendingProfile> */
	private array $pending = [];

	/** @var array<string, array<string, MethodSummary>> */
	private array $methods = [];

	private bool $indexed = false;

	/** @var array<string, array<string, array{list<string>|string|null, bool}>> */
	private array $types = [];

	/** @var array<string, array{string, list<Declaration>, string}>|null */
	private ?array $entries = null;

	/** @var list<InstanceFacts> */
	private array $instanceFacts = [];

	private bool $judgesInstances;

	private ?ConfiguredCalls $configured;

	/** @var array<string, list<array{Argument, string}>> */
	private array $arguments = [];

	/**
	 * @param bool $judgesInstances false: every fact may act on any object, as the syntactic index judges
	 * @param ConfiguredCalls|null $configured the methods a DI configuration may call, which count as called
	 */
	public function __construct(
		ComponentAddIndex $index,
		CollectedDataNode $node,
		bool $judgesInstances = true,
		?ConfiguredCalls $configured = null
	)
	{
		$this->index = $index;
		$this->judgesInstances = $judgesInstances;
		$this->configured = $configured;
		foreach (SentText::decode($node->get(TypedAddsCollector::class)) as $collectedFile => $data) {
			$file = $index->nameOf($collectedFile);
			if ($data[0] === []) {
				$this->collected[$file] = ['', [], []];
				$this->resolved[$file] = [];

				continue;
			}

			[$facts, $declarations, $sites, $packed] = $data[0];
			/** @var array{list<Resolved|null>, array<string, Profile>, Subclasses, 3?: TraitResolutions, 4?: Fluent, 5?: InstanceFacts} $unpacked */
			$unpacked = Packed::unpack($packed);
			if (isset($unpacked[5])) {
				$this->instanceFacts[] = $unpacked[5];
			}

			[$resolved, $profiles, $subclasses] = $unpacked;
			foreach ($unpacked[3] ?? [] as $collectedTraitFile => $traitFacts) {
				$traitFile = $index->nameOf($collectedTraitFile);
				foreach ($traitFacts as $key => $factResolved) {
					$this->traitResolutions[$traitFile][$key][] = $factResolved;
				}
			}

			$this->collected[$file] = [$facts, TypedAddsCollector::decodeDeclarations($declarations), $sites];
			$this->resolved[$file] = $resolved;
			$this->subclasses[$file] = $subclasses;
			$this->fluent[$file] = $unpacked[4] ?? [];
			foreach ($profiles as $class => $profile) {
				$this->profiles[$class] ??= $profile;
			}
		}

		foreach (SentText::decode($node->get(TypedAddsSiteCollector::class)) as $collectedFile => $data) {
			$file = $index->nameOf($collectedFile);
			foreach ($data as $typed) {
				[$key, $classes, $component, $packed] = $typed;
				/** @var array{array<string, Profile>, array<string, array<string, MethodSummary>>} $unpacked */
				$unpacked = $packed === '' ? [[], []] : Packed::unpack($packed);
				[$profiles, $methods] = $unpacked;
				$this->typed($file, $key, $classes, $component);
				if (isset($typed[4])) {
					$this->typed($file, ...$typed[4]);
				}

				foreach ($profiles as $class => $profile) {
					$this->profiles[$class] ??= $profile;
				}

				foreach ($methods as $class => $summaries) {
					foreach ($summaries as $method => $summary) {
						$this->methods[$class][$method] ??= $summary;
					}
				}
			}
		}

		foreach (SentText::decode($node->get(ComponentArgumentCollector::class)) as $file => $entries) {
			foreach ($entries as $entry) {
				foreach ($entry as $argument) {
					$this->arguments[ComponentRemovals::argumentKey($argument[1], $argument[2])][] = [$argument, $file];
				}
			}
		}

		foreach ($this->arguments as $key => $list) {
			usort($list, static fn (array $a, array $b): int => [$a[1], $a[0][4]] <=> [$b[1], $b[0][4]]);
			$this->arguments[$key] = $list;
		}

		foreach (SentText::decode($node->get(PendingClassCollector::class)) as $data) {
			foreach ($data as [$class, $profile]) {
				$this->pending[$class] ??= $profile;
			}
		}
	}

	/** Whether a file no worker analysed was read from the index, whose syntax the collected data does not hash. */
	public function readIndex(): bool
	{
		return $this->indexed;
	}

	public function resolvedOf(string $file): ?array
	{
		return $this->resolved[$file] ?? null;
	}

	public function profile(string $className): ?array
	{
		return $this->profiles[$className] ?? null;
	}

	public function pendingProfile(string $className): ?array
	{
		return $this->pending[$className] ?? null;
	}

	public function methodSummary(string $className, string $method): ?array
	{
		return $this->methods[$className][strtolower($method)] ?? null;
	}

	public function subclassCandidates(): array
	{
		$candidates = [];
		foreach ($this->entries() as $file => [, $declarations]) {
			$collected = isset($this->collected[$file]);
			foreach ($declarations as [$kind, $name]) {
				if ($kind !== DeclaredHierarchy::CLASS_) {
					continue;
				}

				if (!$collected) {
					$candidates[] = [$name, null];
				} elseif (isset($this->subclasses[$file][$name])) {
					$candidates[] = [$name, $this->subclasses[$file][$name]];
				}
			}
		}

		return $candidates;
	}

	public function fluentOverrides(): array
	{
		$overrides = [];
		foreach ($this->entries() as $file => [, $declarations]) {
			$collected = isset($this->collected[$file]);
			foreach ($declarations as [$kind, $name]) {
				if ($kind !== DeclaredHierarchy::CLASS_) {
					continue;
				}

				if (!$collected) {
					$overrides[] = [$name, null];
				} elseif (isset($this->fluent[$file][$name])) {
					$overrides[] = [$name, $this->fluent[$file][$name]];
				}
			}
		}

		return $overrides;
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

	public function traitResolutionsOf(string $file, string $key): array
	{
		return $this->traitResolutions[$file][$key] ?? [];
	}

	public function sitesOf(string $file): ?array
	{
		return isset($this->collected[$file]) ? $this->collected[$file][2] : null;
	}

	public function typeAt(string $file, string $key): ?array
	{
		return $this->types[$file][$key] ?? null;
	}

	public function arguments(): array
	{
		return $this->arguments;
	}

	public function instances(): Instances
	{
		if (!$this->judgesInstances || !$this->index->covers($this->collected)) {
			return Instances::incomplete();
		}

		$named = [];
		$onThis = [];
		$markers = [];
		$methods = [];
		$hands = [];
		$visible = [];
		foreach ($this->instanceFacts as [$fileNamed, $fileOnThis, $fileMarkers, $fileMethods, $fileHands, $fileVisible]) {
			foreach ($fileVisible as $name) {
				$visible[$name] = true;
			}

			foreach ($fileNamed as $name) {
				$named[$name] = true;
			}

			foreach ($fileOnThis as $class => $names) {
				foreach ($names as $name) {
					$onThis[$class][$name] = true;
				}
			}

			foreach ($fileMarkers as $marker) {
				$markers[] = $marker;
			}

			foreach ($fileMethods as $class => [$eligible, $ancestors]) {
				$methods[$class] = [array_fill_keys($eligible, true), $ancestors];
			}

			foreach ($fileHands as [$caller, $method, $position, $tokens, $onThisCall]) {
				$hands[$method][] = [$caller, $position, $tokens, $onThisCall];
			}
		}

		foreach ($this->configured === null ? [] : $this->configured->methodNames() as $name => $_) {
			$named[$name] = true;
		}

		return new Instances(true, $named, $onThis, $markers, $methods, $hands, $visible);
	}

	public function release(): void
	{
		$this->entries = null;
		$this->index->release();
	}

	/**
	 * @return array<string, array{string, list<Declaration>, string}>
	 */
	private function entries(): array
	{
		if ($this->entries === null) {
			$this->entries = [];
			foreach ($this->index->entriesExcept($this->collected) as $file => $entry) {
				$collected = $this->collected[$file] ?? null;
				if ($collected !== null) {
					$this->entries[$file] = ['', $collected[1], $collected[0]];
				} elseif ($entry !== null) {
					$this->entries[$file] = $entry;
					$this->indexed = true;
				}
			}
		}

		return $this->entries;
	}

	/**
	 * @param list<string>|string|null $classes
	 */
	private function typed(string $file, string $key, $classes, bool $component): void
	{
		$known = $this->types[$file][$key] ?? null;
		$this->types[$file][$key] = $known === null
			? [$classes, $component]
			: self::joined($known, $classes, $component);
	}

	/**
	 * The same expression typed in several scopes (a loop, a narrowed branch) is any of them.
	 *
	 * @param array{list<string>|string|null, bool} $known
	 * @param list<string>|string|null $classes
	 * @return array{list<string>|string|null, bool}
	 */
	private static function joined(array $known, $classes, bool $component): array
	{
		$component = $known[1] || $component;
		if ($known[0] === $classes || $classes === TypedAddSites::UNRELATED) {
			return [$known[0], $component];
		}

		if ($known[0] === TypedAddSites::UNRELATED) {
			return [$classes, $component];
		}

		if ($known[0] === null || $classes === null) {
			return [null, $component];
		}

		if (!is_array($known[0]) || !is_array($classes)) {
			return [TypedAddSites::OBJECT, $component];
		}

		foreach ($classes as $class) {
			if (!in_array($class, $known[0], true)) {
				$known[0][] = $class;
			}
		}

		return [$known[0], $component];
	}

}
