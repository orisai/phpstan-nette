<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Nette\Application\UI\Template as UiTemplate;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * The template-class parameters of a method: where it renders one, it renders what its callers pass.
 */
final class TemplateParameters
{

	private function __construct()
	{
	}

	public static function takesTemplate(ReflectionMethod $method, ReflectionProvider $reflectionProvider): bool
	{
		foreach ($method->getParameters() as $parameter) {
			$type = $parameter->getType();
			foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $member) {
				if (
					$member instanceof ReflectionNamedType
					&& !$member->isBuiltin()
					&& $reflectionProvider->hasClass($member->getName())
					&& $reflectionProvider->getClass($member->getName())->is(UiTemplate::class)
				) {
					return true;
				}
			}
		}

		return false;
	}

}
