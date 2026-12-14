<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Nette\ComponentModel\IComponent;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use function array_map;
use function explode;
use function is_int;
use function is_string;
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

	/**
	 * The names an offset of a container reads: Nette's ArrayAccess takes an int offset as its decimal string.
	 *
	 * @return list<string>
	 */
	public static function offsetNames(Type $offset): array
	{
		$names = [];
		foreach ($offset->getConstantScalarValues() as $value) {
			if (!is_string($value) && !is_int($value)) {
				return [];
			}

			$names[] = (string) $value;
		}

		return $names;
	}

	/**
	 * The names the first argument of a component access call reads, an int one of offsetGet() as its decimal string.
	 *
	 * @return list<string>
	 */
	public static function argumentNames(MethodCall $call, Scope $scope): array
	{
		$args = $call->getArgs();
		if ($args === []) {
			return [];
		}

		$type = $scope->getType($args[0]->value);
		if ($call->name instanceof Identifier && $call->name->toLowerString() === 'offsetget') {
			return self::offsetNames($type);
		}

		return array_map(
			static fn (ConstantStringType $name): string => $name->getValue(),
			$type->getConstantStrings(),
		);
	}

	public static function offsetName(?Expr $offset): ?string
	{
		if ($offset instanceof String_) {
			return $offset->value;
		}

		return $offset instanceof Int_ ? (string) $offset->value : null;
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
