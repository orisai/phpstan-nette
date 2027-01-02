<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\BetterReflection\Reflection\Adapter\ReflectionProperty;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;

/**
 * The type of a property's declared default, read off its expression: ReflectionProperty::getDefaultValue() loads the
 * enum a default names a case of.
 */
final class PropertyDefaults
{

	private InitializerExprTypeResolver $typeResolver;

	public function __construct(InitializerExprTypeResolver $typeResolver)
	{
		$this->typeResolver = $typeResolver;
	}

	/**
	 * Whether an object has the value before its constructor runs: a promoted property takes its default there.
	 */
	public static function has(ReflectionProperty $property): bool
	{
		return $property->hasDefaultValue() && !($property->isPromoted() && $property->hasType());
	}

	/**
	 * @return Type null for an untyped property without a default, mixed where PHPStan cannot tell
	 */
	public function typeOf(ReflectionProperty $property): Type
	{
		$default = $property->getBetterReflection()->getDefaultValueExpression();
		if ($default === null) {
			return new NullType();
		}

		$declaring = ReflectedClasses::find($property->getDeclaringClass()->getName());
		if ($declaring === null) {
			return new MixedType(); // @codeCoverageIgnore the property was read off the reflection of a known class
		}

		return $this->typeResolver->getType(
			$default,
			InitializerExprContext::fromClassReflection($declaring),
		);
	}

}
