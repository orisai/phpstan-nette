<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use function array_key_exists;
use function array_values;
use function file_get_contents;
use function strpos;

/**
 * Whether a file of a class or of a class it extends, implements or uses spells a tag at all, so a method of a class
 * none of whose files does is passed over.
 */
final class TagFiles
{

	private const Prefix = '@orisai-';

	/** @var array<string, array<string, bool>> by needle, by class */
	private array $classes = [];

	/** @var array<string, string|null> by file, its text only when it spells a tag at all */
	private array $texts = [];

	/**
	 * @param string $needle a tag or the prefix of tags, starting with @orisai-
	 */
	public function mayWrite(ClassReflection $class, string $needle): bool
	{
		$name = $class->getName();
		if (isset($this->classes[$needle][$name])) {
			return $this->classes[$needle][$name];
		}

		$this->classes[$needle][$name] = false;
		$file = $class->getFileName();
		$parent = $class->getParentClass();
		$may = ($file !== null && $this->spells($file, $needle))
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

	private function spells(string $file, string $needle): bool
	{
		if (!array_key_exists($file, $this->texts)) {
			$text = (string) file_get_contents($file);
			$this->texts[$file] = strpos($text, self::Prefix) !== false ? $text : null;
		}

		$text = $this->texts[$file];

		return $text !== null && strpos($text, $needle) !== false;
	}

}
