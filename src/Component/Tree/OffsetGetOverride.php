<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use PHPStan\Reflection\ClassReflection;

final class OffsetGetOverride
{

	/**
	 * The override (`Class::offsetGet()`) by which an object of the class gives a child read by an offset, null for the
	 * component model's own.
	 */
	public static function of(ClassReflection $class): ?string
	{
		return AttachmentTransitions::overriddenRead($class, 'offsetGet') === null
			? null
			: $class->getNativeMethod('offsetGet')->getDeclaringClass()->getName() . '::offsetGet()';
	}

}
