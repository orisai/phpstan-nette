<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy;

use OriPhpstan\Nette\Forms\Inference\EventPropertyName;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use function in_array;
use function spl_object_id;

/**
 * Determines the on* event a node is lexically nested in — e.g. a getValues() call
 * inside `$form->onSuccess[] = function (...) { ... }` is in the 'onSuccess' event.
 * Lets the form-values projection know it runs in a validated context.
 */
final class LegacyEventContextLocator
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

		foreach (self::index($ast)[1][spl_object_id($handler)] ?? [] as $assign) {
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

		foreach (self::index($ast)[1][spl_object_id($handler)] ?? [] as $assign) {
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

		foreach (self::index($ast)[2][spl_object_id($handler)] ?? [] as $call) {
			if (
				$call->name instanceof Identifier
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
		foreach (self::index($ast)[0] as $handler) {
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

	/**
	 * @param array<Node> $ast
	 * @return array{list<Closure|ArrowFunction>, array<int, list<Assign>>, array<int, list<MethodCall>>}
	 * the closures in walk order, and per closure the assignments and the calls taking it as their first argument
	 */
	private static function index(array $ast): array
	{
		return LegacySyntaxMemo::of($ast, self::class, static function () use ($ast): array {
			$closures = [];
			$assigns = [];
			$calls = [];
			LegacySyntaxMemo::walk($ast, static function (Node $node) use (&$closures, &$assigns, &$calls): void {
				if ($node instanceof Closure || $node instanceof ArrowFunction) {
					$closures[] = $node;
				} elseif (
					$node instanceof Assign
					&& ($node->expr instanceof Closure || $node->expr instanceof ArrowFunction)
				) {
					$assigns[spl_object_id($node->expr)][] = $node;
				} elseif ($node instanceof MethodCall) {
					$first = $node->getRawArgs()[0] ?? null;
					if (
						$first instanceof Arg
						&& ($first->value instanceof Closure || $first->value instanceof ArrowFunction)
					) {
						$calls[spl_object_id($first->value)][] = $node;
					}
				}
			});

			return [$closures, $assigns, $calls];
		});
	}

}
