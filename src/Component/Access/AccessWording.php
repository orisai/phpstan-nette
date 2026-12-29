<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Trace\VendorBoundary;
use PHPStan\Reflection\ClassReflection;
use function implode;
use function in_array;
use function sprintf;

/**
 * How findings name a component inside a scope and the tag allowing what is done with it.
 */
final class AccessWording
{

	public const PREFIX = 'orisai.nette.component.';

	private VendorBoundary $boundary;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(array $firstPartyPaths)
	{
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
	}

	/**
	 * @param list<string|null> $path
	 */
	public function tip(ClassReflection $class, string $actor, string $action, array $path): string
	{
		$class = $class->isAnonymous() ? $class->getParentClass() ?? $class : $class;
		$known = self::knownPath($path);
		$tag = ScopeTag::Name . ' ' . $actor . ' ' . $action . ($known === [] ? '' : ' ' . implode('-', $known));
		$file = $class->getFileName();

		return $file !== null && $this->boundary->isFirstParty($file)
			? sprintf('Add a method to %s, or allow it there by %s.', $class->getDisplayName(), $tag)
			: sprintf('Allow it by %s on %s in a PHPStan stub file.', $tag, $class->getDisplayName());
	}

	/**
	 * @param list<string|null> $path
	 * @return list<string> the names before the first one not known
	 */
	public static function knownPath(array $path): array
	{
		$known = [];
		foreach ($path as $name) {
			if ($name === null) {
				break;
			}

			$known[] = $name;
		}

		return $known;
	}

	/**
	 * @param list<string|null> $path
	 */
	public static function place(array $path, string $class): string
	{
		if ($path === []) {
			return $class;
		}

		return in_array(null, $path, true)
			? sprintf('a component inside %s', self::place(self::knownPath($path), $class))
			: sprintf("'%s' of %s", implode('-', $path), $class);
	}

}
