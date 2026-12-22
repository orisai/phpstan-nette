<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule\Effects;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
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
 * Selections over the tracing core's variable effects the read point, the event locator and the visible adds ask about
 * a body: its own statements and every function-like declared in them.
 */
final class Selection
{

	private const MEMO = 'orisaiNetteReadPointSelection';

	/**
	 * The writes of each variable in walk order: an assignment, a destructuring, a `foreach` key or value, a closure's
	 * `use (&$x)`; an offset or a property target writes none, the variable still holding the same object.
	 *
	 * @return array<string, list<Node>>
	 */
	public static function writesOf(VariableEffects $facts): array
	{
		return self::memo($facts, 'writesOf', static fn (): array => self::writes($facts));
	}

	/**
	 * @return array<string, list<Node>>
	 */
	private static function writes(VariableEffects $facts): array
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
						|| $target instanceof PropertyFetch
						|| $target instanceof NullsafePropertyFetch
						|| $target instanceof StaticPropertyFetch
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
	 * The variables an expression of the body names (a receiver's).
	 *
	 * @return list<string>
	 */
	public static function variablesIn(VariableEffects $facts, Expr $expr): array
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
	 * The variables the body binds by reference (`=&`, `global`, `static`, a by-reference parameter, `foreach`,
	 * destructuring or `use`): any call may change them, so an add made on one proves nothing at a later read.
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
	 * The writes besides assignments: a `foreach` key or value, a destructuring, `catch`, `++`/`--`, a reference rebinding,
	 * and `include`, `eval`, `extract()` and the other functions writing variables by name (every variable).
	 *
	 * @return list<array{int, int, string|null, int, int}> each at the variable written (null for every variable), else at the construct, with the span of the body writing it (the whole file for the body asked about)
	 */
	public static function otherWrites(VariableEffects $facts): array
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
	 * The variables passed by reference that a call may write (`fill($form)` taking `Form &$form`): at the scope tier where a
	 * whole-body pass completed the body in the context, else at the syntax tier, every variable argument.
	 *
	 * @return list<array{int, int, string, int, int}> each at the argument, with the span of the body passing it (the whole file for the body asked about)
	 */
	public static function byReferenceWrites(VariableEffects $facts, string $context = ''): array
	{
		$changes = [];
		foreach (self::region($facts) as $index => [$body]) {
			[$bodyStart, $bodyEnd] = self::span($index, $body);
			$tier = $body->scope()->inContext($context);
			$effects = $tier !== null ? $tier->effects() : $body->effects();
			foreach ($effects as $effect) {
				$variable = $effect->getVariable();
				$name = $effect->getName();
				if (
					$effect->getTier() === Tier::NEVER
					|| ($effect->getKind() !== VariableEffect::MAY_WRITE && $effect->getKind() !== VariableEffect::WRITE)
					|| !$effect->getReason()->is(Reason::BY_REFERENCE)
					|| $variable === null
					|| $name === null
					|| $effect->getPoint()->isEntry()
				) {
					continue;
				}

				$changes[] = [$variable->getStartFilePos(), $variable->getEndFilePos(), $name, $bodyStart, $bodyEnd];
			}
		}

		return $changes;
	}

	/**
	 * The assignments to a variable (`=`, `=&`, `.=`, `??=`) and `unset()` of a variable, which change that variable only,
	 * and the domain's removals of a child: `unset()` of an offset or a property and `removeComponent()` on any receiver.
	 *
	 * @return array{list<array{int, int, string, int, int}>, list<array{int, int}>} the changes, each with the span of the body making them (the whole file for the body asked about), and the removals
	 */
	public static function changes(VariableEffects $facts): array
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
	 * The names of children the body may remove: `unset($c['x'])`, `$c->offsetUnset('x')`, `$c->removeComponent($c['x'])`.
	 *
	 * @return list<array{Node, Expr, string|null}> each the statement or call, the container and the name, null for one not read
	 */
	public static function removedNames(VariableEffects $facts): array
	{
		return self::memo($facts, 'removedNames', static function () use ($facts): array {
			$removed = [];
			$seen = [];
			foreach (self::region($facts) as [$body, $effects]) {
				foreach ($effects as $effect) {
					$at = $effect->getPoint()->getNode();
					if (!$at instanceof Unset_ || isset($seen[spl_object_id($at)])) {
						continue;
					}

					$seen[spl_object_id($at)] = true;
					foreach ($at->vars as $var) {
						if ($var instanceof ArrayDimFetch) {
							$removed[] = [$at, $var->var, ComponentPath::offsetName($var->dim)];
						}
					}
				}

				foreach ($body->calls() as $call) {
					$node = $call->getNode();
					$argument = $call->getArguments()[0] ?? null;
					$name = strtolower($call->getName() ?? '');
					if ($node instanceof MethodCall && $name === 'offsetunset' && $argument !== null) {
						$removed[] = [$node, $node->var, ComponentPath::offsetName($argument->value)];
					} elseif ($node instanceof MethodCall && $name === 'removecomponent' && $argument !== null) {
						$removed[] = [
							$node,
							$node->var,
							$argument->value instanceof ArrayDimFetch
								? ComponentPath::offsetName($argument->value->dim)
								: null,
						];
					}
				}
			}

			return $removed;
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

	/**
	 * Whether the body removes a child anywhere (`unset()` of an offset or a property, `removeComponent()`).
	 */
	public static function removesChild(VariableEffects $facts): bool
	{
		return self::changes($facts)[1] !== [];
	}

	/**
	 * The statements of the list holding a `return` at any depth, a nested function-like's included (an arrow
	 * function's expression is none).
	 *
	 * @param list<Stmt> $stmts
	 * @return array<int, true>
	 */
	public static function returnsIn(VariableEffects $facts, array $stmts): array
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
	 * The method call the body passes the closure or arrow function to as an argument.
	 */
	public static function callTaking(VariableEffects $facts, Node $closure): ?MethodCall
	{
		foreach ($facts->calls() as $call) {
			if ($call->getKind() !== Call::METHOD) {
				continue;
			}

			foreach ($call->getArguments() as $arg) {
				if ($arg->value === $closure) {
					$method = $call->getNode();

					return $method instanceof MethodCall ? $method : null;
				}
			}
		}

		return null;
	}

	/**
	 * The innermost closure (not an arrow function) spanning the position, through every function-like declared in the
	 * body.
	 */
	public static function innermostClosure(VariableEffects $facts, int $position): ?Closure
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
	 * The closures and arrow functions of a file and, per closure, the assignments whose value it is and the method calls
	 * taking it as their first argument; what they mean (an event registration, a rule callback) is the domain's.
	 *
	 * @return array{list<Closure|ArrowFunction>, array<int, list<Assign>>, array<int, list<MethodCall>>}
	 */
	public static function handlers(VariableEffects $facts): array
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

	/**
	 * The domain's removal of a child: `removeComponent()` on any receiver.
	 */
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
