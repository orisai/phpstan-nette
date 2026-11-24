<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PHPStan\Node\CollectedDataNode;
use function in_array;
use function is_array;

/**
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
// The facts of the files the run analysed as their workers collected them, typed, and those of every other first-party
// file from the syntactic index, read on demand.
final class CollectedAddFacts implements AddFacts
{

	private ComponentAddIndex $index;

	/** @var array<string, array{string, list<Declaration>, list<list<list<string>>>}> */
	private array $collected = [];

	/** @var array<string, array<string, array{list<string>|string|null, bool}>> */
	private array $types = [];

	/** @var array<string, array{string, list<Declaration>, string}>|null */
	private ?array $entries = null;

	public function __construct(ComponentAddIndex $index, CollectedDataNode $node)
	{
		$this->index = $index;
		foreach ($node->get(TypedAddsCollector::class) as $file => $data) {
			$this->collected[$file] = $data[0] === []
				? ['', [], []]
				: [$data[0][0], TypedAddsCollector::decodeDeclarations($data[0][1]), $data[0][2]];
		}

		foreach ($node->get(TypedAddsSiteCollector::class) as $file => $data) {
			foreach ($data as [$key, $classes, $component]) {
				$known = $this->types[$file][$key] ?? null;
				$this->types[$file][$key] = $known === null
					? [$classes, $component]
					: self::joined($known, $classes, $component);
			}
		}
	}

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
		return isset($this->collected[$file]) ? $this->collected[$file][2] : null;
	}

	public function typeAt(string $file, string $key): ?array
	{
		return $this->types[$file][$key] ?? null;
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
				}
			}
		}

		return $this->entries;
	}

	// The same expression typed in several scopes (a loop, a narrowed branch) is any of them.

	/**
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
