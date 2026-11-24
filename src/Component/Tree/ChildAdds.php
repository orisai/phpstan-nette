<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

// What may add a child of a name to an object of a class after its constructor, none when nothing can.
interface ChildAdds
{

	/**
	 * @return list<string>
	 */
	public function reasons(string $className, string $name): array;

}
