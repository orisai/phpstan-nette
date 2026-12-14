<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

/**
 * What may add a child of a name to an object of a class after its constructor, none when nothing can; with the classes
 * of an instance, the last name of the path is asked of the child at the path before it.
 */
interface ChildAdds
{

	/**
	 * @param list<string> $instanceClasses
	 * @return list<string>
	 */
	public function reasons(string $className, string $name, array $instanceClasses = [], bool $created = false): array;

}
