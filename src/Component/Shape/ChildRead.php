<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use function array_unshift;
use function count;
use function implode;
use function in_array;
use function strtolower;

/** A read of a child by name in PHP: `$c[$name]`, `$c->getComponent($name)`, `$c->offsetGet($name)`. */
final class ChildRead
{

	private function __construct()
	{
	}

	/**
	 * @return array{Expr, Expr, Expr|null}|null the receiver, the name and the throw argument of a read
	 */
	public static function of(Node $node): ?array
	{
		if ($node instanceof ArrayDimFetch) {
			return $node->dim === null ? null : [$node->var, $node->dim, null];
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| $node->isPartialFunctionApplication()
			|| !in_array(strtolower($node->name->toString()), ['getcomponent', 'offsetget'], true)
		) {
			return null;
		}

		$args = $node->getArgs();
		if ($args === [] || $args[0]->unpack || $args[0]->name !== null || count($args) > 2) {
			return null;
		}

		return [$node->var, $args[0]->value, $args[1]->value ?? null];
	}

	/** Whether the read runs offsetGet() of the receiver. */
	public static function isByOffset(Node $read): bool
	{
		return $read instanceof ArrayDimFetch
			|| (
				$read instanceof MethodCall
				&& $read->name instanceof Identifier
				&& $read->name->toLowerString() === 'offsetget'
			);
	}

	/**
	 * @return string|null the path of literal names a receiver reads from `$this`, '' for `$this` itself
	 */
	public static function pathFromThis(Expr $receiver, Scope $scope): ?string
	{
		$segments = [];
		while (true) {
			if ($receiver instanceof Variable && $receiver->name === 'this') {
				return implode('-', $segments);
			}

			$read = self::of($receiver);
			if ($read === null || $read[2] !== null) {
				return null;
			}

			$names = ComponentPath::offsetNames($scope->getType($read[1]));
			if (count($names) !== 1) {
				return null;
			}

			array_unshift($segments, $names[0]);
			$receiver = $read[0];
		}
	}

}
