<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use function array_values;
use function is_bool;
use function strtolower;

/**
 * Resolves a method tag along the methods a method overrides: its parent class's, its interfaces' where the tag reads
 * them, and the abstract methods of its traits; a private method and a constructor override none.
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
			$inherited[self::key($declaration->getMethod())] ??= $declaration;
		}

		return new ResolvedTag($method, self::declaredOn($tag, $method), array_values($inherited));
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

		return new TagDeclaration($method, $docComment, $tag->valueOf($docComment, $method));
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

	private static function key(MethodReflection $method): string
	{
		return strtolower($method->getDeclaringClass()->getName() . '::' . $method->getName());
	}

}
