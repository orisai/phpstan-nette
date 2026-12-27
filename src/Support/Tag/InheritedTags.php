<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use function array_values;
use function is_bool;
use function strtolower;

/**
 * Resolves a method tag along the methods a method overrides (its parent class's, its interfaces', the abstract methods
 * of its traits; a private method and a constructor override none), and a class tag along the classes a class extends.
 */
final class InheritedTags
{

	/**
	 * @param (callable(ClassReflection): void)|null $visit called with every class whose declaration the answer reads
	 */
	public static function resolve(MethodTag $tag, MethodReflection $method, ?callable $visit = null): ResolvedTag
	{
		if ($visit !== null) {
			$visit($method->getDeclaringClass());
		}

		$inherited = [];
		foreach (self::inherited($tag, $method, $visit) as $declaration) {
			$inherited[strtolower($declaration->describe())] ??= $declaration;
		}

		return ResolvedTag::ofMethod($method, self::declaredOn($tag, $method), array_values($inherited));
	}

	/**
	 * Resolves a class tag along the classes the class extends and implements.
	 *
	 * @param (callable(ClassReflection): void)|null $visit called with every class whose declaration the answer reads
	 */
	public static function resolveClass(ClassTag $tag, ClassReflection $class, ?callable $visit = null): ResolvedTag
	{
		if ($visit !== null) {
			$visit($class);
		}

		$inherited = [];
		foreach (self::inheritedByClass($tag, $class, $visit) as $declaration) {
			$inherited[strtolower($declaration->getClass()->getName())] ??= $declaration;
		}

		return ResolvedTag::ofClass($class, self::declaredOnClass($tag, $class), array_values($inherited));
	}

	/**
	 * The bounds declared above the nearest declarations of a class tag that have none or are not valid.
	 *
	 * @return list<TagDeclaration>
	 */
	public static function boundsAbove(BoundedClassTag $tag, ResolvedTag $resolved): array
	{
		$nearest = [];
		foreach ($resolved->getInherited() as $declaration) {
			$nearest[$declaration->getClass()->getName()] = true;
		}

		$bounds = [];
		foreach ($resolved->getInherited() as $declaration) {
			foreach (self::boundsAboveDeclaration($tag, $declaration) as $bound) {
				$class = $bound->getClass()->getName();
				if (!isset($nearest[$class])) {
					$bounds[$class] = $bound;
				}
			}
		}

		return array_values($bounds);
	}

	/**
	 * @return list<TagDeclaration>
	 */
	private static function boundsAboveDeclaration(BoundedClassTag $tag, TagDeclaration $declaration): array
	{
		if (self::hasBound($tag, $declaration)) {
			return [];
		}

		$bounds = [];
		foreach (self::inheritedByClass($tag, $declaration->getClass(), null) as $above) {
			$found = self::hasBound($tag, $above) ? [$above] : self::boundsAboveDeclaration($tag, $above);
			foreach ($found as $bound) {
				$bounds[] = $bound;
			}
		}

		return $bounds;
	}

	private static function hasBound(BoundedClassTag $tag, TagDeclaration $declaration): bool
	{
		$value = $declaration->getValue();

		return $value !== null && $tag->hasBound($value);
	}

	private static function declaredOnClass(ClassTag $tag, ClassReflection $class): ?TagDeclaration
	{
		$phpDoc = $class->getResolvedPhpDoc();
		$docComment = $phpDoc === null ? null : $phpDoc->getPhpDocString();
		if ($docComment === null || !$tag->isWrittenIn($docComment)) {
			return null;
		}

		return TagDeclaration::ofClass($class, $docComment, $tag->valueOf($docComment, $class));
	}

	/**
	 * @param (callable(ClassReflection): void)|null $visit
	 * @return list<TagDeclaration>
	 */
	private static function inheritedByClass(ClassTag $tag, ClassReflection $class, ?callable $visit): array
	{
		$found = [];
		foreach (self::ancestorsOf($class) as $ancestor) {
			if ($visit !== null) {
				$visit($ancestor);
			}

			$declaration = self::declaredOnClass($tag, $ancestor);
			foreach ($declaration !== null ? [$declaration] : self::inheritedByClass(
				$tag,
				$ancestor,
				$visit,
			) as $nearest) {
				$found[] = $nearest;
			}
		}

		return $found;
	}

	/**
	 * @return list<ClassReflection> the parent class, then the interfaces the class implements or extends directly
	 */
	private static function ancestorsOf(ClassReflection $class): array
	{
		$parent = $class->getParentClass();

		return [...($parent === null ? [] : [$parent]), ...array_values($class->getImmediateInterfaces())];
	}

	/**
	 * The methods the method overrides directly that neither declare nor inherit the tag.
	 *
	 * @return list<MethodReflection>
	 */
	public static function untaggedOverridden(MethodTag $tag, MethodReflection $method): array
	{
		$name = $method->getName();
		if ($method->isPrivate() || strtolower($name) === '__construct') {
			return [];
		}

		$class = $method->getDeclaringClass();
		$untagged = [];
		$overridden = [];
		$parent = $class->getParentClass();
		if ($parent !== null && $parent->hasNativeMethod($name)) {
			$overridden[] = $parent->getNativeMethod($name);
		}

		foreach ($class->getImmediateInterfaces() as $interface) {
			if ($interface->hasNativeMethod($name)) {
				$overridden[] = $interface->getNativeMethod($name);
			}
		}

		foreach ($class->getTraits() as $trait) {
			if (!$trait->hasNativeMethod($name)) {
				continue;
			}

			$traitMethod = $trait->getNativeMethod($name);
			$abstract = $traitMethod->isAbstract();
			if (is_bool($abstract) ? $abstract : $abstract->yes()) {
				$overridden[] = $traitMethod;
			}
		}

		foreach ($overridden as $ancestorMethod) {
			if (
				!$ancestorMethod->isPrivate()
				&& self::declaredOn($tag, $ancestorMethod) === null
				&& self::inherited($tag, $ancestorMethod, null) === []
			) {
				$untagged[] = $ancestorMethod;
			}
		}

		return $untagged;
	}

	private static function declaredOn(MethodTag $tag, MethodReflection $method): ?TagDeclaration
	{
		$docComment = $method->getDocComment();
		if ($docComment === null || !$tag->isWrittenIn($docComment)) {
			return null;
		}

		return TagDeclaration::ofMethod($method, $docComment, $tag->valueOf($docComment, $method));
	}

	/**
	 * @param (callable(ClassReflection): void)|null $visit
	 * @return list<TagDeclaration>
	 */
	private static function inherited(MethodTag $tag, MethodReflection $method, ?callable $visit): array
	{
		$name = $method->getName();
		if ($method->isPrivate() || strtolower($name) === '__construct') {
			return [];
		}

		$class = $method->getDeclaringClass();
		$overridden = [];
		$parent = $class->getParentClass();
		if ($parent !== null) {
			$overridden[] = $parent;
		}

		foreach ($class->getImmediateInterfaces() as $interface) {
			$overridden[] = $interface;
		}

		$found = [];
		foreach ($overridden as $ancestor) {
			if ($visit !== null) {
				$visit($ancestor);
			}

			if (!$ancestor->hasNativeMethod($name)) {
				continue;
			}

			$ancestorMethod = $ancestor->getNativeMethod($name);
			if ($ancestorMethod->isPrivate()) {
				continue;
			}

			$declaration = self::declaredOn($tag, $ancestorMethod);
			foreach ($declaration !== null ? [$declaration] : self::inherited(
				$tag,
				$ancestorMethod,
				$visit,
			) as $nearest) {
				$found[] = $nearest;
			}
		}

		foreach ($class->getTraits() as $trait) {
			if ($visit !== null) {
				$visit($trait);
			}

			if (!$trait->hasNativeMethod($name)) {
				continue;
			}

			$traitMethod = $trait->getNativeMethod($name);
			$abstract = $traitMethod->isAbstract();
			if (!(is_bool($abstract) ? $abstract : $abstract->yes())) {
				continue;
			}

			$declaration = self::declaredOn($tag, $traitMethod);
			if ($declaration !== null) {
				$found[] = $declaration;
			}
		}

		return $found;
	}

}
