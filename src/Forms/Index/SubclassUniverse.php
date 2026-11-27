<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Component\Adds\AddFacts;
use OriPhpstan\Nette\Component\Adds\DeclaredHierarchy;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function implode;
use function sha1;
use function sort;
use function strlen;
use function strncmp;
use function substr;

// The concrete classes the first-party files declare extending a class (the classes the component side's add index
// reads): what an abstract class holds is what one of them holds. An answer joining theirs depends on the set
// (fingerprint()), so a subclass appearing or leaving moves it.
final class SubclassUniverse
{

	private const KEY_PREFIX = "subclasses\x1f";

	private AddFacts $declarations;

	private ReflectionProvider $reflectionProvider;

	private ?DeclaredHierarchy $hierarchy = null;

	/** @var array<string, list<string>> */
	private array $subclasses = [];

	public function __construct(AddFacts $declarations, ReflectionProvider $reflectionProvider)
	{
		$this->declarations = $declarations;
		$this->reflectionProvider = $reflectionProvider;
	}

	public static function key(string $class): string
	{
		return self::KEY_PREFIX . $class;
	}

	public static function classOf(string $ipKey): ?string
	{
		return strncmp($ipKey, self::KEY_PREFIX, strlen(self::KEY_PREFIX)) === 0
			? substr($ipKey, strlen(self::KEY_PREFIX))
			: null;
	}

	/**
	 * @return list<string>
	 */
	public function concreteSubclassesOf(string $class): array
	{
		if (isset($this->subclasses[$class])) {
			return $this->subclasses[$class];
		}

		if (!$this->reflectionProvider->hasClass($class)) {
			return $this->subclasses[$class] = [];
		}

		$ancestor = $this->reflectionProvider->getClass($class);
		$this->hierarchy ??= new DeclaredHierarchy($this->reflectionProvider, $this->declarations->declarations());
		$found = [];
		foreach ($this->hierarchy->classes() as $name) {
			if (!$this->hierarchy->mayDerive($name, $ancestor) || !$this->reflectionProvider->hasClass($name)) {
				continue;
			}

			$candidate = $this->reflectionProvider->getClass($name);
			if (!$candidate->isAbstract() && !$candidate->isAnonymous() && $candidate->isSubclassOfClass($ancestor)) {
				$found[$candidate->getName()] = true;
			}
		}

		$names = array_keys($found);
		sort($names);

		return $this->subclasses[$class] = $names;
	}

	public function fingerprint(string $class): string
	{
		return sha1(implode("\n", $this->concreteSubclassesOf($class)));
	}

}
