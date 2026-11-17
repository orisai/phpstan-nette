<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Nette\ComponentModel\IComponent;
use function explode;
use function preg_match;

final class ComponentPath
{

	// Nette\ComponentModel\Container::NameRegexp, private there: addComponent() applies it to every
	// name it stores and getComponent() to every segment it fails to find.
	private const NAME_PATTERN = '#^[a-zA-Z0-9_]+$#D';

	private function __construct()
	{
	}

	/**
	 * @return non-empty-list<string>
	 */
	public static function split(string $name): array
	{
		return explode(IComponent::NameSeparator, $name);
	}

	public static function isValidSegment(string $segment): bool
	{
		return preg_match(self::NAME_PATTERN, $segment) === 1;
	}

	// One predicate with isValidSegment() on purpose: a registerable name and a walkable segment are
	// the same regexp. A whole path may contain the separator neither accepts, so split() it first.
	public static function isValidRegistrationName(string $name): bool
	{
		return self::isValidSegment($name);
	}

}
