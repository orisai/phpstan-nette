<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use function array_values;
use function file_get_contents;
use function strpos;

/**
 * Whether a file of a class or of a class it extends, implements or uses spells a tag at all, so a method of a class
 * none of whose files does is passed over.
 */
final class TagFiles
{

	/** @var array<string, array<string, bool>> by needle, by class */
	private array $classes = [];

	/** @var array<string, string> */
	private array $contents = [];

	public function mayWrite(ClassReflection $class, string $needle): bool
	{
		$name = $class->getName();
		if (isset($this->classes[$needle][$name])) {
			return $this->classes[$needle][$name];
		}

		$this->classes[$needle][$name] = false;
		$file = $class->getFileName();
		$parent = $class->getParentClass();
		$may = ($file !== null && strpos(
			$this->contents[$file] ??= (string) file_get_contents($file),
			$needle,
		) !== false)
			|| ($parent !== null && $this->mayWrite($parent, $needle));
		foreach ($may ? [] : [...array_values($class->getImmediateInterfaces()), ...array_values(
			$class->getTraits(),
		)] as $related) {
			if ($this->mayWrite($related, $needle)) {
				$may = true;

				break;
			}
		}

		return $this->classes[$needle][$name] = $may;
	}

}
