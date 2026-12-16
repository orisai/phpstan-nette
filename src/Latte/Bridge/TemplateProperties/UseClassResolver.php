<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Reflection\ReflectionProvider;
use function strpos;
use function strtolower;
use function substr;

/** The classes a use of FileUses names, a method's result ("class::method") resolved by its declared return type. */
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
			if (
				!$this->reflectionProvider->hasClass($owner)
				|| !$this->reflectionProvider->getClass($owner)->hasNativeMethod($method)
			) {
				$resolved[] = FileUses::UNKNOWN;

				continue;
			}

			$names = [];
			foreach ($this->reflectionProvider->getClass($owner)->getNativeMethod($method)->getVariants() as $variant) {
				foreach ($variant->getReturnType()->getObjectClassNames() as $returned) {
					$names[] = strtolower($returned);
				}
			}

			foreach ($names === [] ? [FileUses::UNKNOWN] : $names as $returned) {
				$resolved[] = $returned;
			}
		}

		return $resolved;
	}

}
