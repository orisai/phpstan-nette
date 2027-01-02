<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Toolkit\Fixtures\ClassLoading;

use OriPhpstan\Nette\Support\ReflectedClasses;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionProperty as ReflectionPropertyAdapter;
use ReflectionClass;
use ReflectionMethod;
use function class_exists;
use function constant;
use function defined;
use function get_parent_class;
use function interface_exists;
use function is_a;
use function is_callable;
use function is_subclass_of;
use function method_exists;
use function strlen;

final class Loads
{

	/**
	 * @param class-string $name
	 * @param mixed $value
	 */
	public function mayLoad(string $name, $value, ReflectionClass $class, ReflectionPropertyAdapter $property): void
	{
		class_exists($name);
		interface_exists($name, true);
		is_a($name, self::class, true);
		is_subclass_of($name, self::class);
		method_exists($name, 'run');
		get_parent_class($name);
		is_callable($value);
		constant($name . '::NAME');
		defined('App\Any::NAME');
		new ReflectionClass($name);
		new ReflectionMethod('App\Any', 'run');
		new $name();
		$name::run();
		$name::NAME;
		$name::$property;
		$property->getDefaultValue();
		$class->getConstants();
		$class->newInstance();
	}

	public function loadsNothing(string $name, object $object): void
	{
		class_exists($name, false);
		class_exists(ReflectedClasses::class);
		is_a($name, self::class);
		is_a($object, self::class, true);
		method_exists($object, 'run');
		defined('T_ENUM');
		constant('T_STRING');
		new ReflectionClass($object);
		new ReflectionMethod(ReflectedClasses::class, 'find');
		$object::class;
		self::class;
		strlen($name);
	}

}
