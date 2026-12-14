<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

/**
 * The children of components as the traced paths build them: what a read of the path (`a-b` is `['a']['b']`) on an
 * object of the owner class gives after its constructor, or null when the path is no component path.
 */
interface ComponentChildren
{

	public function childOf(string $ownerClass, string $path): ?ChildAnswer;

	/**
	 * The same for an object of exactly the owner class, its subclasses' overrides not run.
	 */
	public function exactChildOf(string $ownerClass, string $path): ?ChildAnswer;

}
