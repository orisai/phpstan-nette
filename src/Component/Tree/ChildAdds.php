<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

// What may add a child of a name to an object of a class after its constructor, none when nothing can. With the classes
// of an instance, the name is a path whose last name is asked of the child at the path before it, an object of those
// classes, held by an object of the class.
interface ChildAdds
{

	/**
	 * @param list<string> $instanceClasses
	 * @return list<string>
	 */
	public function reasons(string $className, string $name, array $instanceClasses = [], bool $created = false): array;

}
