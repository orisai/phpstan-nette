<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use function in_array;
use function strtolower;

// The classes the object an append writes to may be of, the files of the tree answer they were read from, and for each
// class its own name and supertypes (lower case; null for a class that does not exist), which decide whether the
// append may reach a firing class without reflecting the class again. Kept across runs with what it was resolved from:
// the files of every class reflected for it and the classes found absent (ResolvedAppendStore).
final class ResolvedAppend
{

	/** @var list<string> */
	private array $classes;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, list<string>|null> */
	private array $kin;

	/** @var list<string> */
	private array $dependencies;

	/** @var list<string> */
	private array $absent;

	/**
	 * @param list<string> $classes
	 * @param list<string> $readFiles
	 * @param array<string, list<string>|null> $kin
	 * @param list<string> $dependencies
	 * @param list<string> $absent
	 */
	public function __construct(array $classes, array $readFiles, array $kin, array $dependencies, array $absent)
	{
		$this->classes = $classes;
		$this->readFiles = $readFiles;
		$this->kin = $kin;
		$this->dependencies = $dependencies;
		$this->absent = $absent;
	}

	/**
	 * @param array<mixed> $data
	 */
	public static function fromArray(array $data): self
	{
		/** @var array{list<string>, list<string>, array<string, list<string>|null>, list<string>, list<string>} $data */
		return new self($data[0], $data[1], $data[2], $data[3], $data[4]);
	}

	/**
	 * @return array{list<string>, list<string>, array<string, list<string>|null>, list<string>, list<string>}
	 */
	public function toArray(): array
	{
		return [$this->classes, $this->readFiles, $this->kin, $this->dependencies, $this->absent];
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	/**
	 * @return list<string>|null
	 */
	public function getKin(string $className): ?array
	{
		return $this->kin[$className] ?? null;
	}

	/**
	 * @return list<string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

	/**
	 * @return list<string>
	 */
	public function getAbsent(): array
	{
		return $this->absent;
	}

	// One of the classes is the firing class, a supertype or a subtype of it, given the firing class's own name and
	// supertypes in lower case.

	/**
	 * @param array<string, true> $supertypes
	 */
	public function mayBe(string $className, array $supertypes): bool
	{
		$own = strtolower($className);
		foreach ($this->classes as $name) {
			$kin = $this->kin[$name] ?? null;
			if ($kin === null) {
				continue;
			}

			if (isset($supertypes[$kin[0]]) || in_array($own, $kin, true)) {
				return true;
			}
		}

		return false;
	}

}
