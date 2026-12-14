<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use PHPStan\Reflection\ClassReflection;
use function in_array;
use function sort;
use function strtolower;

/**
 * The concrete subclasses of a class the class hierarchy index knows, in either project type; an answer reading them
 * depends on the class's hierarchy value, so a subclass appearing, leaving or changing what it declares moves it.
 *
 * @phpstan-import-type Subclass from HierarchyAnswer
 */
final class SubclassUniverse
{

	private ?Finality $finality;

	public function __construct(?Finality $finality)
	{
		$this->finality = $finality;
	}

	/**
	 * The hierarchy value an answer reading the class's subclasses rests on.
	 *
	 * @return array{string, string}|null null where the index does not answer
	 */
	public function dependency(ClassReflection $class): ?array
	{
		return $this->finality === null ? null : $this->finality->dependency($class, $class->getFileName());
	}

	/**
	 * The class a name stands for: the original of a literal class_alias() of the scanned code, so an alias and its
	 * original share every answer keyed by class name.
	 */
	public function canonical(string $class): string
	{
		return $this->finality === null ? $class : $this->finality->canonicalName($class);
	}

	/**
	 * The value an answer resolving the name rests on.
	 *
	 * @return array{string, string}|null null without the index
	 */
	public function aliasDependency(string $class): ?array
	{
		return $this->finality === null ? null : $this->finality->aliasDependency($class);
	}

	public function isClosedProject(): bool
	{
		return $this->finality !== null && $this->finality->isClosedProject();
	}

	/**
	 * @return array{list<string>, bool}|null the named concrete subclasses, sorted, and whether an anonymous one
	 *   exists; null where the index does not answer (no Finality, a final class, a class not scanned)
	 */
	public function concreteSubclassesOf(ClassReflection $class): ?array
	{
		return $this->select($class, null);
	}

	/**
	 * The concrete subclasses that may answer differently than the class: those declaring one of the methods,
	 * themselves or through a class between, or using a trait the index does not read.
	 *
	 * @param list<string> $methods lowercase
	 * @return array{list<string>, bool}|null
	 */
	public function changingSubclassesOf(ClassReflection $class, array $methods): ?array
	{
		return $this->select($class, $methods);
	}

	/**
	 * @param list<string>|null $methods
	 * @return array{list<string>, bool}|null
	 */
	private function select(ClassReflection $class, ?array $methods): ?array
	{
		$answer = $this->finality === null ? null : $this->finality->hierarchyOf($class, $class->getFileName());
		if ($answer === null) {
			return null;
		}

		$byName = [];
		foreach ($answer->getSubclasses() as $subclass) {
			$byName[strtolower($subclass['name'])] = $subclass;
		}

		$names = [];
		$anonymous = false;
		foreach ($answer->getConcreteSubclasses() as $subclass) {
			if ($methods !== null && !$this->changes($subclass, $byName, $methods)) {
				continue;
			}

			if ($subclass['name'] === 'class@anonymous') {
				$anonymous = true;
			} else {
				$names[] = $subclass['name'];
			}
		}

		sort($names);

		return [$names, $anonymous];
	}

	/**
	 * @param Subclass $subclass
	 * @param array<string, Subclass> $byName
	 * @param list<string> $methods
	 */
	private function changes(array $subclass, array $byName, array $methods): bool
	{
		$seen = [];
		$current = $subclass;
		while ($current !== null) {
			if ($current['foreignTraits'] !== []) {
				return true;
			}

			foreach ($current['methods'] as $method => $_) {
				if (in_array($method, $methods, true)) {
					return true;
				}
			}

			$parent = $current['parent'] === null ? null : strtolower($this->canonical($current['parent']));
			if ($parent === null || isset($seen[$parent])) {
				return false;
			}

			$seen[$parent] = true;
			$current = $byName[$parent] ?? null;
		}

		return false;
	}

}
