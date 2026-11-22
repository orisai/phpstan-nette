<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use function in_array;

/**
 * Determines the on* event a node is lexically nested in — e.g. a getValues() call
 * inside `$form->onSuccess[] = function (...) { ... }` is in the 'onSuccess' event.
 * Lets the form-values projection know it runs in a validated context.
 */
final class EventContextLocator
{

	/**
	 * @param array<Node> $ast
	 */
	public static function enclosingEventName(array $ast, Expr $target): ?string
	{
		$handler = self::innermostEnclosingHandler($ast, $target);
		if ($handler === null) {
			return null;
		}

		foreach ((new NodeFinder())->findInstanceOf($ast, Assign::class) as $assign) {
			if ($assign->expr !== $handler) {
				continue;
			}

			$var = $assign->var;
			if ($var instanceof ArrayDimFetch) {
				$var = $var->var;
			}

			if (!$var instanceof PropertyFetch || !$var->name instanceof Identifier) {
				continue;
			}

			$property = $var->name->toString();
			if (EventPropertyName::matches($property)) {
				return $property;
			}
		}

		return null;
	}

	/**
	 * The on* event and the object whose event it is (`$button` of `$button->onClick[] = function () {...}`) of the
	 * closure enclosing the node, when that closure is an event handler.
	 *
	 * @param array<Node> $ast
	 * @return array{string, Expr}|null
	 */
	public static function enclosingEventRegistration(array $ast, Expr $target): ?array
	{
		$handler = self::innermostEnclosingHandler($ast, $target);
		if ($handler === null) {
			return null;
		}

		foreach ((new NodeFinder())->findInstanceOf($ast, Assign::class) as $assign) {
			if ($assign->expr !== $handler) {
				continue;
			}

			$var = $assign->var instanceof ArrayDimFetch ? $assign->var->var : $assign->var;
			if (
				$var instanceof PropertyFetch
				&& $var->name instanceof Identifier
				&& EventPropertyName::matches($var->name->toString())
			) {
				return [$var->name->toString(), $var->var];
			}
		}

		return null;
	}

	/**
	 * @param array<Node> $ast
	 * @return Closure|ArrowFunction|null
	 */
	public static function innermostClosure(array $ast, Expr $target): ?Expr
	{
		return self::innermostEnclosingHandler($ast, $target);
	}

	/**
	 * @param array<Node> $ast
	 */
	public static function isInClosure(array $ast, Expr $target): bool
	{
		return self::innermostEnclosingHandler($ast, $target) !== null;
	}

	/**
	 * Whether the innermost closure enclosing the node is a validator or filter Nette runs while it validates the
	 * form: the first argument of `addRule()`, `addFilter()` or `addCondition()`.
	 *
	 * @param array<Node> $ast
	 */
	public static function isInRuleCallback(array $ast, Expr $target): bool
	{
		$handler = self::innermostEnclosingHandler($ast, $target);
		if ($handler === null) {
			return false;
		}

		foreach ((new NodeFinder())->findInstanceOf($ast, MethodCall::class) as $call) {
			$first = $call->getRawArgs()[0] ?? null;
			if (
				$first instanceof Arg
				&& $first->value === $handler
				&& $call->name instanceof Identifier
				&& in_array($call->name->toLowerString(), ['addrule', 'addfilter', 'addcondition'], true)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<Node> $ast
	 * @return Closure|ArrowFunction|null
	 */
	private static function innermostEnclosingHandler(array $ast, Expr $target): ?Expr
	{
		$pos = $target->getStartFilePos();
		$best = null;
		$bestSpan = null;
		foreach ((new NodeFinder())->findInstanceOf($ast, FunctionLike::class) as $handler) {
			if (!$handler instanceof Closure && !$handler instanceof ArrowFunction) {
				continue;
			}

			$start = $handler->getStartFilePos();
			$end = $handler->getEndFilePos();
			if ($pos < $start || $pos > $end) {
				continue;
			}

			$span = $end - $start;
			if ($bestSpan === null || $span < $bestSpan) {
				$best = $handler;
				$bestSpan = $span;
			}
		}

		return $best;
	}

}
