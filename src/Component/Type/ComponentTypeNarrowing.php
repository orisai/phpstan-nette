<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Type;

use PHPStan\Type\Type;

// An area's own type of a component (a form shape) narrowed to a subclass the component tree proves, or null when
// the type is not the area's; and whether the area's answer for the children of a container wins over the tree's.
interface ComponentTypeNarrowing
{

	public function narrowedTo(Type $type, string $class): ?Type;

	public function answersChildrenOf(Type $containerType): bool;

}
