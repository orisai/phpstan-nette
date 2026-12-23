<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use PHPStan\Reflection\ClassReflection;
use function sprintf;
use function strlen;
use function substr;

final class OffsetGetOverride
{

	public const METHOD = '::offsetGet()';

	/**
	 * The override (`Class::offsetGet()`) by which an object of the class gives a child read by an offset, null for the
	 * component model's own.
	 */
	public static function of(ClassReflection $class): ?string
	{
		return AttachmentTransitions::overriddenRead($class, 'offsetGet') === null
			? null
			: $class->getNativeMethod('offsetGet')->getDeclaringClass()->getName() . self::METHOD;
	}

	/**
	 * The override by which an object of one of the classes gives the child, one certain on its object first.
	 *
	 * @param list<ClassReflection> $classes
	 * @return array{string, bool}|null the override and whether only subclasses of others of the classes have one
	 */
	public static function ofAny(array $classes): ?array
	{
		$ofSubclass = null;
		foreach ($classes as $class) {
			$override = self::of($class);
			if ($override === null) {
				continue;
			}

			if (!self::extendsPlain($class, $classes)) {
				return [$override, false];
			}

			$ofSubclass ??= [$override, true];
		}

		return $ofSubclass;
	}

	/**
	 * Whether another of the classes is one the class extends, its own objects reading by the component model's method.
	 *
	 * @param list<ClassReflection> $classes
	 */
	private static function extendsPlain(ClassReflection $class, array $classes): bool
	{
		foreach ($classes as $other) {
			if (!$other->isAbstract() && $class->isSubclassOfClass($other) && self::of($other) === null) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Why a read may give a child the tree lacks where only a subclass of the container's class has the override.
	 */
	public static function subclassReason(string $override): string
	{
		return sprintf(ChildExistence::SUBCLASS_OVERRIDES, substr($override, 0, -strlen(self::METHOD)), 'offsetGet');
	}

}
