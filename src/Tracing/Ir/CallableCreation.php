<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node as AstNode;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use function count;
use function is_array;

// An expression creating a callable value: a closure, an arrow function, a first-class callable, or an array naming an
// object's or a class's method (`[$this, 'method']`, `[Foo::class, 'method']`). Creating one runs nothing.
final class CallableCreation
{

	private function __construct()
	{
	}

	public static function creates(Expr $expr): bool
	{
		if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
			return true;
		}

		if ($expr instanceof CallLike) {
			return !$expr instanceof New_ && $expr->isPartialFunctionApplication();
		}

		return $expr instanceof Array_ && self::methodArray($expr) !== null;
	}

	// The receiver and the method name of a callable array.

	/**
	 * @return array{Expr, string}|null
	 */
	public static function methodArray(Array_ $array): ?array
	{
		if (count($array->items) !== 2) {
			return null;
		}

		[$object, $method] = $array->items;
		if (
			$object->key !== null
			|| $method->key !== null
			|| $object->byRef
			|| $method->byRef
			|| $object->unpack
			|| $method->unpack
			|| !$method->value instanceof String_
		) {
			return null;
		}

		$receiver = $object->value;
		$named = $receiver instanceof ClassConstFetch
			? $receiver->name instanceof Identifier && $receiver->name->toLowerString() === 'class'
			: !$receiver instanceof Scalar && !$receiver instanceof Array_ && !$receiver instanceof ConstFetch;

		return $named ? [$receiver, $method->value->value] : null;
	}

	// The callables the nodes create where they are evaluated, not those created inside a closure, which are created
	// when it runs.

	/**
	 * @param array<mixed> $nodes
	 * @return list<Expr>
	 */
	public static function in(array $nodes): array
	{
		$found = [];
		self::collect($nodes, $found);

		return $found;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param list<Expr> $found
	 */
	private static function collect(array $nodes, array &$found): void
	{
		foreach ($nodes as $node) {
			if (!$node instanceof AstNode || $node instanceof Function_ || $node instanceof ClassLike) {
				continue;
			}

			if ($node instanceof Expr && self::creates($node)) {
				$found[] = $node;
				if ($node instanceof Closure || $node instanceof ArrowFunction) {
					continue;
				}
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				self::collect(is_array($sub) ? $sub : [$sub], $found);
			}
		}
	}

}
