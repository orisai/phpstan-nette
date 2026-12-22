<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_map;
use function strpos;
use function strtolower;
use function substr;

/**
 * The classes a use of FileUses names, a method's result ("class::method") and a property ("class::$property") resolved
 * by their declared types.
 */
final class UseClassResolver
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param list<string> $classes
	 * @return list<string>
	 */
	public function resolved(array $classes): array
	{
		$resolved = [];
		foreach ($classes as $class) {
			$separator = strpos($class, '::');
			if ($separator === false) {
				$resolved[] = $class;

				continue;
			}

			$owner = substr($class, 0, $separator);
			$method = substr($class, $separator + 2);
			if ($method[0] === '$') {
				foreach ($this->propertyClasses($owner, substr($method, 1)) as $held) {
					$resolved[] = $held;
				}

				continue;
			}

			if (
				!$this->reflectionProvider->hasClass($owner)
				|| !$this->reflectionProvider->getClass($owner)->hasNativeMethod($method)
			) {
				$resolved[] = FileUses::UNKNOWN;

				continue;
			}

			$names = [];
			foreach ($this->reflectionProvider->getClass($owner)->getNativeMethod($method)->getVariants() as $variant) {
				$declared = self::classesOf($variant->getReturnType());
				foreach ($declared === [] ? self::classesOf($variant->getNativeReturnType()) : $declared as $returned) {
					$names[] = $returned;
				}
			}

			foreach ($names === [] ? [FileUses::UNKNOWN] : $names as $returned) {
				$resolved[] = $returned;
			}
		}

		return $resolved;
	}

	/**
	 * @return list<string>
	 */
	private function propertyClasses(string $class, string $property): array
	{
		if (
			!$this->reflectionProvider->hasClass($class)
			|| !$this->reflectionProvider->getClass($class)->hasInstanceProperty($property)
		) {
			return [FileUses::UNKNOWN];
		}

		$names = self::classesOf(
			$this->reflectionProvider->getClass($class)
				->getInstanceProperty($property, new OutOfClassScope())
				->getReadableType(),
		);

		return $names === [] ? [FileUses::UNKNOWN] : $names;
	}

	/**
	 * @return list<string>
	 */
	private static function classesOf(Type $type): array
	{
		return array_map(
			static fn (string $class): string => strtolower($class),
			TypeCombinator::removeNull($type)->getObjectClassNames(),
		);
	}

}
