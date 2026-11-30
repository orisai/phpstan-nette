<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule\Effects;

use OriPhpstan\Trace\Facts\Call;
use OriPhpstan\Trace\Facts\Declaration;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\StoppingPoint;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use function array_keys;
use function array_pop;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function ksort;
use function spl_object_id;
use function strtolower;
use function usort;
use const PHP_INT_MAX;

/**
 * The read point's historical answers about a body's variables, reproduced as named selections over the tracing core's
 * variable effects (the old syntax walks run beside them in Unit\Forms\Rule\Effects). A body here is its own
 * statements and, at any depth, every function-like declared in them (closures, arrow functions, functions, methods),
 * as the old walk descended into all of them.
 */
final class Selection
{

	private const MEMO = 'orisaiNetteReadPointSelection';

	/**
	 * The writes of each variable in walk order, as `ReadPoint::writesOf()` collected them. Quirks: a property or
	 * static property target is a write of every variable it names (`$form->foo = 1` writes `$form`, `$o->{$n} = 1`
	 * writes `$n` too), a destructuring of every variable its targets and keys name, an offset target (`$a['k'] = 1`)
	 * of none; a closure's `use (&$x)` is a write of `$x`; ignored: `catch`, `static`, `global`, `++`/`--`,
	 * by-reference arguments, `unset()`, `extract()`/`compact()`/variable variables, `include`, `eval`.
	 *
	 * @return array<string, list<Node>>
	 */
	public static function writesAsReadPoint(VariableEffects $facts): array
	{
		return self::memo($facts, 'writes', static fn (): array => self::writes($facts, true));
	}

	/**
	 * The writes of each variable as `writesAsReadPoint()`, but a property's or static property's target (`$form->foo =
	 * 1`) modifies the object and writes no variable (ruling 2026-11-30): the variable still holds the same form.
	 *
	 * @return array<string, list<Node>>
	 */
	public static function writesOfReadPoint(VariableEffects $facts): array
	{
		return self::memo($facts, 'writesOf', static fn (): array => self::writes($facts, false));
	}

	/**
	 * @return array<string, list<Node>>
	 */
	private static function writes(VariableEffects $facts, bool $propertyTargets): array
	{
		$entries = [];
		foreach (self::region($facts) as [$body, $effects]) {
			$variables = null;
			$seen = [];
			foreach ($effects as $effect) {
				$at = $effect->getPoint()->getNode();
				$id = spl_object_id($at);
				if ($at instanceof Closure) {
					$name = $effect->getName();
					if (
						$effect->getKind() === VariableEffect::EXPOSED
						&& $effect->getReason()->is(Reason::CLOSURE_USE, 'byReference')
						&& $name !== null
					) {
						$entries[] = [$at, $name];
					}

					continue;
				}

				if (isset($seen[$id])) {
					continue;
				}

				if ($at instanceof Assign || $at instanceof AssignRef || $at instanceof AssignOp) {
					$targets = [$at->var];
				} elseif ($at instanceof Foreach_) {
					$targets = $at->keyVar === null ? [$at->valueVar] : [$at->valueVar, $at->keyVar];
				} else {
					continue;
				}

				$seen[$id] = true;
				$names = [];
				foreach ($targets as $target) {
					if ($target instanceof Variable) {
						if (is_string($target->name)) {
							$names[$target->name] = true;
						}

						continue;
					}

					if (
						$target instanceof ArrayDimFetch
						|| (
							!$propertyTargets
							&& (
								$target instanceof PropertyFetch
								|| $target instanceof NullsafePropertyFetch
								|| $target instanceof StaticPropertyFetch
							)
						)
					) {
						continue;
					}

					$variables ??= self::variables($effects);
					foreach (self::namedWithin($variables, $target) as $name) {
						$names[$name] = true;
					}

					foreach (self::declaredWithin($body, $target) as $name) {
						$names[$name] = true;
					}
				}

				foreach ($names as $name => $_) {
					$entries[] = [$at, $name];
				}
			}
		}

		self::inWalkOrder($entries);
		$writes = [];
		foreach ($entries as [$node, $name]) {
			$writes[$name][] = $node;
		}

		return $writes;
	}

	/**
	 * The spans that change a variable or the component tree, as `ReadPoint::changedBetween()` collected them: an
	 * assignment of any kind to a variable (`=`, `=&`, `.=`, `??=`) changes it; `unset()` of anything and the DOMAIN
	 * event `removeComponent()` (a method call by that name on any receiver) change every variable (null). Quirks: a
	 * destructuring, a foreach, a closure's `use (&$x)`, `catch`, `++`, by-reference arguments, `include` and
	 * `extract()` change nothing; a write inside a nested closure's body counts as a change where it is written.
	 *
	 * @return list<array{int, int, string|null}>
	 */
	public static function changesAsReadPoint(VariableEffects $facts): array
	{
		return self::memo($facts, 'changes', static function () use ($facts): array {
			$changes = [];
			foreach (self::region($facts) as [$body, $effects]) {
				$seen = [];
				foreach ($effects as $effect) {
					$at = $effect->getPoint()->getNode();
					$id = spl_object_id($at);
					if (isset($seen[$id])) {
						continue;
					}

					if ($at instanceof Unset_) {
						$seen[$id] = true;
						$changes[] = [$at->getStartFilePos(), $at->getEndFilePos(), null];
					} elseif (
						($at instanceof Assign || $at instanceof AssignRef || $at instanceof AssignOp)
						&& $at->var instanceof Variable
						&& is_string($at->var->name)
					) {
						$seen[$id] = true;
						$changes[] = [$at->getStartFilePos(), $at->getEndFilePos(), $at->var->name];
					}
				}

				foreach ($body->calls() as $call) {
					if (self::removesComponent($call)) {
						$node = $call->getNode();
						$changes[] = [$node->getStartFilePos(), $node->getEndFilePos(), null];
					}
				}
			}

			return $changes;
		});
	}

	/**
	 * The variables an expression of the body names, as `ReadPoint::changedBetween()` collected them from a receiver.
	 *
	 * @return list<string>
	 */
	public static function variablesInAsReadPoint(VariableEffects $facts, Expr $expr): array
	{
		return self::namedWithin(
			self::memo($facts, 'variables', static function () use ($facts): array {
				$effects = [];
				foreach (self::region($facts) as [, $list]) {
					foreach ($list as $effect) {
						$effects[] = $effect;
					}
				}

				return self::variables($effects);
			}),
			$expr,
		);
	}

	/**
	 * The variables the body binds by reference (`=&` either side, `global`, `static`, a by-reference parameter, a
	 * `foreach` or destructuring by reference, a closure's `use (&$x)` in the body or in a function-like it declares):
	 * any call may change them, so an add made on one proves nothing at a later read (ruling 2026-11-30).
	 *
	 * @return array<string, true>
	 */
	public static function boundByReference(VariableEffects $facts): array
	{
		return self::memo($facts, 'boundByReference', static function () use ($facts): array {
			$bound = [];
			foreach (self::region($facts) as $index => [$body, $effects]) {
				foreach ($index === 0 ? $body->effects() : $effects as $effect) {
					$name = $effect->getName();
					$reason = $effect->getReason();
					if (
						$name !== null
						&& (
							($index === 0 && $effect->getKind() === VariableEffect::BIND)
							|| (
								$effect->getKind() === VariableEffect::EXPOSED
								&& (
									$reason->is(Reason::CLOSURE_USE, 'byReference')
									|| ($index === 0 && ($reason->is(Reason::GLOBAL) || $reason->is(Reason::STATIC)))
								)
							)
						)
					) {
						$bound[$name] = true;
					}
				}
			}

			return $bound;
		});
	}

	/**
	 * The writes `ReadPoint::changedBetween()` ignored (ruling 2026-11-30): a `foreach` key or value, a destructuring,
	 * `catch`, `++`/`--`, a reference rebinding (`$f = &$other`), and `include`, `eval`, `extract()` and the other
	 * functions writing variables by name (every variable); each at the variable written, else at the construct, with
	 * the span of the body writing it (the whole file for the body asked about).
	 *
	 * @return list<array{int, int, string|null, int, int}>
	 */
	public static function ignoredWritesOfReadPoint(VariableEffects $facts): array
	{
		return self::memo($facts, 'ignoredWrites', static function () use ($facts): array {
			$changes = [];
			foreach (self::region($facts) as $index => [$body, $effects]) {
				[$bodyStart, $bodyEnd] = self::span($index, $body);
				foreach ($effects as $effect) {
					$kind = $effect->getKind();
					$reason = $effect->getReason();
					if (
						$effect->getTier() === Tier::NEVER
						|| !in_array($kind, [
							VariableEffect::WRITE,
							VariableEffect::UPDATE,
							VariableEffect::BIND,
							VariableEffect::MAY_WRITE,
						], true)
						|| $reason->is(Reason::ASSIGN)
						|| $reason->is(Reason::ASSIGN_OPERATOR)
						|| $reason->is(Reason::BY_REFERENCE)
						|| $reason->is(Reason::REFERENCED)
					) {
						continue;
					}

					$at = $effect->getVariable() ?? $effect->getPoint()->getNode();
					$changes[] = [$at->getStartFilePos(), $at->getEndFilePos(), $effect->getName(), $bodyStart, $bodyEnd];
				}
			}

			return $changes;
		});
	}

	/**
	 * The assignments to a variable (`=`, `=&`, `.=`, `??=`) and `unset()` of a variable, which changes that variable
	 * only (ruling 2026-11-30), with the span of the body making them (the whole file for the body asked about), and
	 * the DOMAIN's removals of a child: `unset()` of an offset or a property (`unset($form['x'])`) and
	 * `removeComponent()` on any receiver, wherever they are.
	 *
	 * @return array{list<array{int, int, string, int, int}>, list<array{int, int}>}
	 */
	public static function changesOfReadPoint(VariableEffects $facts): array
	{
		return self::memo($facts, 'changesOfReadPoint', static function () use ($facts): array {
			$assigns = [];
			$removals = [];
			foreach (self::region($facts) as $index => [$body, $effects]) {
				[$bodyStart, $bodyEnd] = self::span($index, $body);
				$seen = [];
				$removed = [];
				foreach ($effects as $effect) {
					$at = $effect->getPoint()->getNode();
					$id = spl_object_id($at);
					if ($at instanceof Unset_) {
						$variable = $effect->getVariable();
						$name = $effect->getName();
						if ($effect->getKind() === VariableEffect::UNSET && $variable !== null && $name !== null) {
							$assigns[] = [
								$variable->getStartFilePos(),
								$variable->getEndFilePos(),
								$name,
								$bodyStart,
								$bodyEnd,
							];
						} elseif (!isset($removed[$id])) {
							$removed[$id] = true;
							$removals[] = [$at->getStartFilePos(), $at->getEndFilePos()];
						}
					} elseif (
						!isset($seen[$id])
						&& ($at instanceof Assign || $at instanceof AssignRef || $at instanceof AssignOp)
						&& $at->var instanceof Variable
						&& is_string($at->var->name)
					) {
						$seen[$id] = true;
						$assigns[] = [$at->getStartFilePos(), $at->getEndFilePos(), $at->var->name, $bodyStart, $bodyEnd];
					}
				}

				foreach ($body->calls() as $call) {
					if (self::removesComponent($call)) {
						$node = $call->getNode();
						$removals[] = [$node->getStartFilePos(), $node->getEndFilePos()];
					}
				}
			}

			return [$assigns, $removals];
		});
	}

	/**
	 * @return array{int, int}
	 */
	private static function span(int $index, VariableEffects $body): array
	{
		$node = $body->getNode();

		return $index === 0 ? [-1, PHP_INT_MAX] : [$node->getStartFilePos(), $node->getEndFilePos()];
	}

	// Whether the body removes a child anywhere (`unset()` of anything, `removeComponent()`).
	public static function removesAsReadPoint(VariableEffects $facts): bool
	{
		foreach (self::changesAsReadPoint($facts) as [, , $name]) {
			if ($name === null) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The statements of the list holding a `return` at any depth, a nested function-like's included (an arrow
	 * function's expression is none).
	 *
	 * @param list<Stmt> $stmts
	 * @return array<int, true>
	 */
	public static function returnsAsReadPoint(VariableEffects $facts, array $stmts): array
	{
		$positions = self::memo($facts, 'returns', static function () use ($facts): array {
			$positions = [];
			foreach (self::region($facts) as [$body]) {
				foreach ($body->flow()->stoppingPoints() as $stop) {
					if ($stop->getKind() === StoppingPoint::RETURN && $stop->getNode() instanceof Return_) {
						$positions[] = $stop->getNode()->getStartFilePos();
					}
				}
			}

			return $positions;
		});
		$returns = [];
		foreach ($positions as $position) {
			foreach ($stmts as $index => $stmt) {
				if ($stmt->getStartFilePos() <= $position && $position <= $stmt->getEndFilePos()) {
					$returns[$index] = true;
				}
			}
		}

		ksort($returns);

		return $returns;
	}

	/**
	 * The outermost closure or arrow function in the statement spanning the position, and the method call it is an
	 * argument of, as `ReadPoint::closureAt()`/`callHandedTo()` found them; a function-like that is neither (a method of
	 * an anonymous class) is looked through.
	 *
	 * @return array{Closure|ArrowFunction, MethodCall|null}|null
	 */
	public static function closureAsReadPoint(VariableEffects $facts, Stmt $stmt, int $position): ?array
	{
		$body = $facts;
		while (true) {
			$found = null;
			foreach ($body->declarations() as $declaration) {
				$node = $declaration->getNode();
				if (
					$node->getStartFilePos() <= $position
					&& $position <= $node->getEndFilePos()
					&& $stmt->getStartFilePos() <= $node->getStartFilePos()
					&& $node->getEndFilePos() <= $stmt->getEndFilePos()
				) {
					$found = $declaration;

					break;
				}
			}

			if ($found === null) {
				return null;
			}

			$node = $found->getNode();
			if (!$node instanceof Closure && !$node instanceof ArrowFunction) {
				$body = $found->effects();

				continue;
			}

			foreach ($body->calls() as $call) {
				if ($call->getKind() !== Call::METHOD) {
					continue;
				}

				foreach ($call->getArguments() as $arg) {
					if ($arg->value === $node) {
						$method = $call->getNode();

						return [$node, $method instanceof MethodCall ? $method : null];
					}
				}
			}

			return [$node, null];
		}
	}

	/**
	 * The innermost closure (not an arrow function) spanning the position, as `VisibleAdds::innermostClosure()` found
	 * it, through every function-like declared in the body.
	 */
	public static function innermostClosureAsVisibleAdds(VariableEffects $facts, int $position): ?Closure
	{
		$innermost = null;
		foreach (self::declared($facts) as $declaration) {
			$node = $declaration->getNode();
			if (
				$node instanceof Closure
				&& $node->getStartFilePos() <= $position
				&& $position <= $node->getEndFilePos()
				&& (
					$innermost === null
					|| $node->getEndFilePos() - $node->getStartFilePos()
						< $innermost->getEndFilePos() - $innermost->getStartFilePos()
				)
			) {
				$innermost = $node;
			}
		}

		return $innermost;
	}

	/**
	 * The closures and arrow functions of a file and, per closure, the assignments whose value it is and the method
	 * calls taking it as their first argument, as `EventContextLocator::index()` collected them; what they mean
	 * (an event registration, a rule callback) is the domain's.
	 *
	 * @return array{list<Closure|ArrowFunction>, array<int, list<Assign>>, array<int, list<MethodCall>>}
	 */
	public static function handlersAsEventContextLocator(VariableEffects $facts): array
	{
		return self::memo($facts, 'handlers', static function () use ($facts): array {
			$closures = [];
			foreach (self::declared($facts) as $declaration) {
				$node = $declaration->getNode();
				if ($node instanceof Closure || $node instanceof ArrowFunction) {
					$closures[] = $node;
				}
			}

			$assigns = [];
			$calls = [];
			foreach (self::region($facts) as [$body, $effects]) {
				$seen = [];
				foreach ($effects as $effect) {
					$at = $effect->getPoint()->getNode();
					if (
						$at instanceof Assign
						&& !isset($seen[spl_object_id($at)])
						&& ($at->expr instanceof Closure || $at->expr instanceof ArrowFunction)
					) {
						$seen[spl_object_id($at)] = true;
						$assigns[spl_object_id($at->expr)][] = $at;
					}
				}

				foreach ($body->calls() as $call) {
					$first = $call->getArguments()[0] ?? null;
					$node = $call->getNode();
					if (
						$call->getKind() === Call::METHOD
						&& $node instanceof MethodCall
						&& $first !== null
						&& ($first->value instanceof Closure || $first->value instanceof ArrowFunction)
					) {
						$calls[spl_object_id($first->value)][] = $node;
					}
				}
			}

			return [$closures, $assigns, $calls];
		});
	}

	// The DOMAIN's removal of a child: `removeComponent()` on any receiver.
	private static function removesComponent(Call $call): bool
	{
		$name = $call->getName();

		return $call->getKind() === Call::METHOD && $name !== null && strtolower($name) === 'removecomponent';
	}

	/**
	 * @return list<array{VariableEffects, list<VariableEffect>}> the body and every function-like it declares at any
	 * depth, each with its effects but those of its entry
	 */
	private static function region(VariableEffects $facts): array
	{
		$region = [];
		$pending = [$facts];
		while ($pending !== []) {
			$body = array_pop($pending);
			$effects = [];
			foreach ($body->effects() as $effect) {
				if (!$effect->getPoint()->isEntry()) {
					$effects[] = $effect;
				}
			}

			$region[] = [$body, $effects];
			foreach ($body->declarations() as $declaration) {
				$pending[] = $declaration->effects();
			}
		}

		return $region;
	}

	/**
	 * @return list<Declaration>
	 */
	private static function declared(VariableEffects $facts): array
	{
		return self::memo($facts, 'declared', static function () use ($facts): array {
			$declared = [];
			$pending = [$facts];
			while ($pending !== []) {
				$body = array_pop($pending);
				foreach ($body->declarations() as $declaration) {
					$declared[] = $declaration;
					$pending[] = $declaration->effects();
				}
			}

			return $declared;
		});
	}

	/**
	 * Every variable a function-like declared in the written place names, its parameters and captures included (a
	 * closure as a property name: `$o->{function ($z) {}} = 1`).
	 *
	 * @return list<string>
	 */
	private static function declaredWithin(VariableEffects $body, Expr $target): array
	{
		$names = [];
		foreach ($body->declarations() as $declaration) {
			$node = $declaration->getNode();
			if (
				!$declaration->isInWrittenPlace()
				|| $node->getStartFilePos() < $target->getStartFilePos()
				|| $node->getEndFilePos() > $target->getEndFilePos()
			) {
				continue;
			}

			$pending = [$declaration->effects()];
			while ($pending !== []) {
				$declared = array_pop($pending);
				foreach ($declared->effects() as $effect) {
					$variable = $effect->getVariable();
					if ($variable !== null && is_string($variable->name)) {
						$names[] = $variable->name;
					}
				}

				foreach ($declared->declarations() as $inner) {
					$pending[] = $inner->effects();
				}
			}
		}

		return $names;
	}

	/**
	 * @param list<VariableEffect> $effects
	 * @return list<array{int, int, string}> the variables the effects are on, by position
	 */
	private static function variables(array $effects): array
	{
		$variables = [];
		foreach ($effects as $effect) {
			$variable = $effect->getVariable();
			if ($variable !== null && is_string($variable->name)) {
				$variables[spl_object_id($variable)] = [
					$variable->getStartFilePos(),
					$variable->getEndFilePos(),
					$variable->name,
				];
			}
		}

		$variables = array_values($variables);
		usort($variables, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

		return $variables;
	}

	/**
	 * @param list<array{int, int, string}> $variables
	 * @return list<string>
	 */
	private static function namedWithin(array $variables, Expr $target): array
	{
		$start = $target->getStartFilePos();
		$end = $target->getEndFilePos();
		$low = 0;
		$high = count($variables);
		while ($low < $high) {
			$middle = $low + $high >> 1;
			if ($variables[$middle][0] < $start) {
				$low = $middle + 1;
			} else {
				$high = $middle;
			}
		}

		$names = [];
		for ($i = $low; $i < count($variables) && $variables[$i][0] <= $end; $i++) {
			if ($variables[$i][1] <= $end) {
				$names[] = $variables[$i][2];
			}
		}

		return $names;
	}

	/**
	 * @param list<array{Node, string}> $entries
	 */
	private static function inWalkOrder(array &$entries): void
	{
		$order = [];
		foreach ($entries as $index => [$node]) {
			$order[$index] = [$node->getStartFilePos(), -$node->getEndFilePos(), $index];
		}

		$indexes = array_keys($order);
		usort($indexes, static fn (int $a, int $b): int => $order[$a] <=> $order[$b]);
		$sorted = [];
		foreach ($indexes as $index) {
			$sorted[] = $entries[$index];
		}

		$entries = $sorted;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	private static function memo(VariableEffects $facts, string $key, callable $compute)
	{
		$node = $facts->getNode();
		$memo = $node->getAttribute(self::MEMO);
		if (is_array($memo) && $memo[0] === $facts && isset($memo[1][$key])) {
			return $memo[1][$key][0];
		}

		$value = $compute();
		$known = is_array($memo) && $memo[0] === $facts ? $memo[1] : [];
		$known[$key] = [$value];
		$node->setAttribute(self::MEMO, [$facts, $known]);

		return $value;
	}

}
