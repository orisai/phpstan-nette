<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function in_array;
use function strncmp;
use function strtolower;

/**
 * @phpstan-type Declaration array{0: self::CLASS_|self::INTERFACE_|self::TRAIT_, 1: string, 2: list<string>, 3: list<string>, 4: list<string>}
 */
// What the first-party declarations say a class may extend or use, without reflecting it: a class is a subclass of
// another, or uses a trait, only if a declaration of its name, or of a first-party supertype it names, says so, or a
// class outside first-party code it reaches does by reflection; it may have a method only if such a declaration, a
// first-party trait it uses or a class outside first-party code it reaches declares it, or it uses a trait outside
// first-party code. A name declared twice counts with each declaration. A class declared once declares a method where
// its declaration does. A declaration that cannot run is none (ComponentAdds::running()); one of an alias's name is its
// original.
final class DeclaredHierarchy
{

	public const CLASS_ = 'class';

	public const INTERFACE_ = 'interface';

	public const TRAIT_ = 'trait';

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, list<array{string, list<string>, list<string>, list<string>}>> */
	private array $declarations = [];

	/** @var list<string> */
	private array $classes = [];

	/** @var array<string, bool> */
	private array $derives = [];

	/** @var array<string, bool> */
	private array $uses = [];

	/** @var array<string, bool> */
	private array $has = [];

	/** @var callable(string): string */
	private $canonical;

	/**
	 * @param list<Declaration> $declarations
	 * @param (callable(string): string)|null $canonical
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		array $declarations,
		?callable $canonical = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->canonical = $canonical ?? static fn (string $class): string => $class;
		foreach ($declarations as [$kind, $name, $supertypes, $traits, $methods]) {
			// A declaration of an alias's name never runs (`if (false)` beside class_alias()): the name is its original.
			if (strtolower(($this->canonical)($name)) !== strtolower($name)) {
				continue;
			}

			$this->declarations[strtolower($name)][] = [$kind, $supertypes, $traits, $methods];
			if ($kind === self::CLASS_) {
				$this->classes[] = $name;
			}
		}
	}

	/**
	 * The classes declared, in the order of their files.
	 *
	 * @return list<string>
	 */
	public function classes(): array
	{
		return $this->classes;
	}

	public function declaresOnce(string $class, string $method): bool
	{
		$class = ($this->canonical)($class);
		$declarations = $this->declarations[strtolower($class)] ?? [];

		return count($declarations) === 1
			&& $declarations[0][0] === self::CLASS_
			&& in_array(strtolower($method), $declarations[0][3], true);
	}

	public function mayDerive(string $name, ClassReflection $ancestor): bool
	{
		$name = ($this->canonical)($name);
		$ancestorName = ($this->canonical)($ancestor->getName());
		if (
			strtolower($ancestorName) !== strtolower($ancestor->getName())
			&& $this->reflectionProvider->hasClass($ancestorName)
		) {
			$ancestor = $this->reflectionProvider->getClass($ancestorName);
		}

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

	// A method other than createComponent() counts wherever it is declared, createComponent() outside nette/*.
	public function mayHaveFactory(string $name, ?string $factory): bool
	{
		$name = ($this->canonical)($name);
		$lower = strtolower($name);
		$key = $lower . "\0" . strtolower((string) $factory);
		if (isset($this->has[$key])) {
			return $this->has[$key];
		}

		$this->has[$key] = false;
		if (!isset($this->declarations[$lower])) {
			return $this->has[$key] = $this->hasFactoryOutside($name, $factory);
		}

		foreach ($this->declarations[$lower] as [, $supertypes, $traits, $methods]) {
			if (
				in_array('createcomponent', $methods, true)
				|| ($factory !== null && in_array(strtolower($factory), $methods, true))
			) {
				return $this->has[$key] = true;
			}

			foreach ([...$supertypes, ...$traits] as $ancestor) {
				if ($this->mayHaveFactory($ancestor, $factory)) {
					return $this->has[$key] = true;
				}
			}
		}

		return false;
	}

	public function mayUse(string $name, string $trait): bool
	{
		$name = ($this->canonical)($name);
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

	private function hasFactoryOutside(string $name, ?string $factory): bool
	{
		if (!$this->reflectionProvider->hasClass($name)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($name);
		if ($class->isTrait()) {
			return true;
		}

		$native = $class->getNativeReflection();

		return ($factory !== null && $native->hasMethod($factory))
			|| (
				$native->hasMethod('createComponent')
				&& strncmp($native->getMethod('createComponent')->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
			);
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
