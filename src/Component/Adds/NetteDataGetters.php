<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PHPStan\Reflection\ClassReflection;
use function in_array;
use function strncmp;
use function strtolower;

// Nette's methods and magic properties that give data, never a container, although some declare `mixed`, no type or
// `object` (ruling of 2026-11-25): a method a class resolves to counts where nette declares it on a listed class or a
// nette subclass of one; a first-party override is judged by its own declared type. NetteDataGettersTest pins the
// table against the installed framework, at runtime and by the declared types.
final class NetteDataGetters
{

	public const METHODS = [
		'Nette\Forms\Control' => ['getvalue'],
		'Nette\Forms\Controls\BaseControl' => ['getvalue', 'getrawvalue', 'gethttpdata'],
		'Nette\Forms\Form' => ['gethttpdata'],
		'Nette\Forms\Container' => ['getvalues', 'getuntrustedvalues', 'getunsafevalues'],
		'Nette\Utils\Html' => ['gettext', 'gethtml', 'getattribute', 'getname'],
		'Nette\Http\IRequest' => [
			'getquery',
			'getpost',
			'getfile',
			'getfiles',
			'getcookie',
			'getcookies',
			'getheader',
			'getheaders',
			'geturl',
			'getmethod',
			'getrawbody',
			'getremoteaddress',
			'getremotehost',
		],
		'Nette\Application\UI\Component' => ['getparameter', 'getparameters'],
		'Nette\Application\Request' => ['getparameter', 'getparameters', 'getpost', 'getfiles', 'getmethod'],
	];

	// A magic property read through the getter of its name.
	public const PROPERTIES = [
		'Nette\Forms\Controls\BaseControl' => ['value' => 'getvalue'],
	];

	// The magic getters of an element's attributes (`getTitle()`, `getHref()`).
	private const MAGIC_GETTERS = 'Nette\Utils\Html';

	public static function returnsData(ClassReflection $class, string $method): bool
	{
		$lower = strtolower($method);
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($method)) {
			return strncmp($lower, 'get', 3) === 0
				&& $native->hasMethod('__call')
				&& $native->getMethod('__call')->getDeclaringClass()->getName() === self::MAGIC_GETTERS;
		}

		$declaring = $native->getMethod($method)->getDeclaringClass();
		if (strncmp($declaring->getName(), 'Nette\\', 6) !== 0) {
			return false;
		}

		foreach (self::METHODS as $listed => $methods) {
			if (
				in_array($lower, $methods, true)
				&& ($declaring->getName() === $listed || $declaring->isSubclassOf($listed))
			) {
				return true;
			}
		}

		return false;
	}

	public static function readsData(ClassReflection $class, string $property): bool
	{
		$lower = strtolower($property);
		$native = $class->getNativeReflection();
		if (
			$native->hasProperty($property)
			&& strncmp($native->getProperty($property)->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
		) {
			return false;
		}

		foreach (self::PROPERTIES as $listed => $properties) {
			if (isset($properties[$lower]) && $class->is($listed)) {
				return self::returnsData($class, $properties[$lower]);
			}
		}

		return false;
	}

}
