<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Nette\Application\UI\Template as UiTemplate;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use function is_a;

/**
 * The template-class parameters of a method: where it renders one, it renders what its callers pass.
 */
final class TemplateParameters
{

	private function __construct()
	{
	}

	public static function takesTemplate(ReflectionMethod $method): bool
	{
		foreach ($method->getParameters() as $parameter) {
			$type = $parameter->getType();
			foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $member) {
				if (
					$member instanceof ReflectionNamedType
					&& !$member->isBuiltin()
					&& is_a($member->getName(), UiTemplate::class, true)
				) {
					return true;
				}
			}
		}

		return false;
	}

}
