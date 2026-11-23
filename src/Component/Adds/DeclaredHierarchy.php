<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function in_array;
use function strtolower;

/**
 * @phpstan-type Declaration array{0: self::CLASS_|self::INTERFACE_|self::TRAIT_, 1: string, 2: list<string>, 3: list<string>, 4: list<string>}
 */
// What the first-party declarations say a class may extend or use, without reflecting it: a class is a subclass of
// another, or uses a trait, only if a declaration of its name, or of a first-party supertype it names, says so, or a
// class outside first-party code it reaches does by reflection. A name declared twice counts with each declaration.
// A class declared once declares a method where its declaration does.
final class DeclaredHierarchy
{

	public const CLASS_ = 'class';

	public const INTERFACE_ = 'interface';

	public const TRAIT_ = 'trait';

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, list<array{string, list<string>, list<string>, list<string>}>> */
	private array $declarations = [];

	/** @var array<string, bool> */
	private array $derives = [];

	/** @var array<string, bool> */
	private array $uses = [];

	/**
	 * @param list<Declaration> $declarations
	 */
	public function __construct(ReflectionProvider $reflectionProvider, array $declarations)
	{
		$this->reflectionProvider = $reflectionProvider;
		foreach ($declarations as [$kind, $name, $supertypes, $traits, $methods]) {
			$this->declarations[strtolower($name)][] = [$kind, $supertypes, $traits, $methods];
		}
	}

	public function declaresOnce(string $class, string $method): bool
	{
		$declarations = $this->declarations[strtolower($class)] ?? [];

		return count($declarations) === 1
			&& $declarations[0][0] === self::CLASS_
			&& in_array(strtolower($method), $declarations[0][3], true);
	}

	public function mayDerive(string $name, ClassReflection $ancestor): bool
	{
		$lower = strtolower($name);
		$key = $lower . "\0" . strtolower($ancestor->getName());
		if (isset($this->derives[$key])) {
			return $this->derives[$key];
		}

		$this->derives[$key] = false;
		if ($lower === strtolower($ancestor->getName())) {
			return $this->derives[$key] = true;
		}

		if (!isset($this->declarations[$lower])) {
			if (!$this->reflectionProvider->hasClass($name)) {
				return false;
			}

			$class = $this->reflectionProvider->getClass($name);

			return $this->derives[$key] = $class->getName() === $ancestor->getName()
				|| $class->isSubclassOfClass($ancestor);
		}

		foreach ($this->declarations[$lower] as [, $supertypes]) {
			foreach ($supertypes as $supertype) {
				if ($this->mayDerive($supertype, $ancestor)) {
					return $this->derives[$key] = true;
				}
			}
		}

		return false;
	}

	public function mayUse(string $name, string $trait): bool
	{
		$lower = strtolower($name);
		$key = $lower . "\0" . strtolower($trait);
		if (isset($this->uses[$key])) {
			return $this->uses[$key];
		}

		$this->uses[$key] = false;
		if (!isset($this->declarations[$lower])) {
			return $this->uses[$key] = $this->usedOutside($name, $trait);
		}

		foreach ($this->declarations[$lower] as [$kind, $supertypes, $traits]) {
			foreach ($traits as $used) {
				if (strtolower($used) === strtolower($trait) || $this->mayUse($used, $trait)) {
					return $this->uses[$key] = true;
				}
			}

			if ($kind !== self::CLASS_) {
				continue;
			}

			foreach ($supertypes as $supertype) {
				if ($this->mayUse($supertype, $trait)) {
					return $this->uses[$key] = true;
				}
			}
		}

		return false;
	}

	// A trait outside first-party code may use any trait; a class there uses one where reflection says it or an
	// ancestor does.
	private function usedOutside(string $name, string $trait): bool
	{
		if (!$this->reflectionProvider->hasClass($name)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($name);
		if ($class->isTrait()) {
			return true;
		}

		foreach ([$class, ...$class->getParents()] as $level) {
			if (isset($level->getTraits(true)[$trait])) {
				return true;
			}
		}

		return false;
	}

}
