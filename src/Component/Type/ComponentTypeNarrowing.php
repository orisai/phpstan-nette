<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Type;

use PHPStan\Type\Type;

/**
 * An area's own type of a component (a form shape) narrowed to a subclass the component tree proves.
 */
interface ComponentTypeNarrowing
{

	/**
	 * @return Type|null null when the type is not the area's
	 */
	public function narrowedTo(Type $type, string $class): ?Type;

}
