<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\SubmitButton;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use function in_array;
use function is_string;
use function spl_object_id;

// A submit button's `setValidationScope([...])`: when the button submits, Nette validates the controls of the scope only,
// and getValues() reads only them (`Container::getValues()` takes the submitter's scope). Each control outside the scope
// records the button (ComponentSlot::getScopedOutBy()); which buttons reach a getValues() call is decided where it is
// read (SubmitterContext), from what the button's click handlers do. The replicator's addRemoveOnClick() sets an
// empty scope, and both its addRemoveOnClick() and addCreateOnClick() empty the form's onSuccess in their click handler.
final class ValidationScopes
{

	private const BUTTON_FACTORIES = [
		'addsubmit' => SubmitButton::class,
		'addbutton' => Button::class,
		'addimagebutton' => ImageButton::class,
		'addimage' => ImageButton::class,
	];

	/**
	 * @param array<Node\Stmt> $stmts
	 */
	public static function apply(
		FormShape $shape,
		array $stmts,
		string $formName,
		HandlerEnds $ends,
		Scope $scope
	): FormShape
	{
		$finder = new NodeFinder();
		$controlVars = [];
		$buttonVars = [];
		$buttons = [];
		foreach ($finder->findInstanceOf($stmts, Assign::class) as $assign) {
			$name = $assign->var instanceof Variable && is_string($assign->var->name) ? $assign->var->name : null;
			if ($name === null) {
				continue;
			}

			$added = self::addedName($assign->expr, $formName);
			if ($added !== null) {
				$controlVars[$name] = $added;
			}

			$button = self::button($assign->expr, $formName, $controlVars, $buttonVars);
			if ($button !== null) {
				$buttonVars[$name] = $button['id'];
				$buttons[$button['id']] = ($buttons[$button['id']] ?? $button) + ['vars' => []];
				$buttons[$button['id']]['vars'][] = $name;
			}
		}

		$facts = [];
		foreach ($finder->findInstanceOf($stmts, MethodCall::class) as $call) {
			if (!$call->name instanceof Identifier) {
				continue;
			}

			$method = $call->name->toLowerString();
			if (!in_array($method, ['setvalidationscope', 'addremoveonclick', 'addcreateonclick'], true)) {
				continue;
			}

			$button = self::button($call->var, $formName, $controlVars, $buttonVars);
			if ($button === null && $method === 'addremoveonclick') {
				$button = ['id' => 'node:' . spl_object_id($call), 'name' => null, 'class' => SubmitButton::class];
			}

			if ($button === null) {
				continue;
			}

			$id = $button['id'];
			$buttons[$id] = ($buttons[$id] ?? $button) + ['vars' => []];
			$facts[$id] ??= ['scopes' => [], 'handlers' => [], 'clears' => false, 'line' => $call->getStartLine()];
			$args = $call->getRawArgs();
			if ($method === 'setvalidationscope') {
				$scopeArg = $args[0] ?? null;
				if (!$scopeArg instanceof Node\Arg) {
					continue;
				}

				if ($scopeArg->value instanceof ConstFetch && $scopeArg->value->name->toLowerString() === 'null') {
					continue;
				}

				$facts[$id]['scopes'][] = self::scopeNames($scopeArg->value, $formName, $controlVars);
				$facts[$id]['line'] = $call->getStartLine();

				continue;
			}

			$facts[$id]['clears'] = true;
			if ($method === 'addremoveonclick') {
				$facts[$id]['scopes'][] = [];
			}

			foreach ($args as $arg) {
				if ($arg instanceof Node\Arg && !$arg->value instanceof ConstFetch) {
					$facts[$id]['handlers'][] = $arg->value;
				}
			}
		}

		foreach ($finder->findInstanceOf($stmts, Assign::class) as $assign) {
			$target = $assign->var instanceof ArrayDimFetch ? $assign->var->var : $assign->var;
			if (
				!$target instanceof PropertyFetch
				|| !$target->name instanceof Identifier
				|| $target->name->toLowerString() !== 'onclick'
			) {
				continue;
			}

			$button = self::button($target->var, $formName, $controlVars, $buttonVars);
			if ($button === null || !isset($facts[$button['id']])) {
				continue;
			}

			if ($assign->var instanceof ArrayDimFetch) {
				$facts[$button['id']]['handlers'][] = $assign->expr;
			} elseif ($assign->expr instanceof Array_) {
				foreach ($assign->expr->items as $item) {
					$facts[$button['id']]['handlers'][] = $item->value;
				}
			}
		}

		foreach ($facts as $id => $fact) {
			if ($fact['scopes'] === []) {
				continue;
			}

			$end = Certainty::NEVER;
			foreach ($fact['handlers'] as $handler) {
				$handlerEnd = $ends->ofHandler($handler, $scope);
				if ($handlerEnd === Certainty::HAPPENS) {
					$end = Certainty::HAPPENS;

					break;
				}

				if ($handlerEnd === Certainty::MAYBE) {
					$end = Certainty::MAYBE;
				}
			}

			$button = $buttons[$id];
			$submitter = new ScopedSubmitter(
				$button['name'],
				$button['vars'],
				$button['class'],
				$end,
				$fact['clears'],
				$fact['line'],
				!in_array(null, $fact['scopes'], true),
			);
			foreach ($fact['scopes'] as $names) {
				$shape = self::outside($shape, $names ?? [], $submitter);
			}
		}

		return $shape;
	}

	/**
	 * @param array<string, string> $controlVars
	 * @param array<string, string> $buttonVars
	 * @return array{id: string, name: string|null, class: string}|null
	 */
	private static function button(Expr $expr, string $formName, array $controlVars, array $buttonVars): ?array
	{
		while ($expr instanceof MethodCall) {
			$factory = $expr->name instanceof Identifier
				? self::BUTTON_FACTORIES[$expr->name->toLowerString()] ?? null
				: null;
			$receiver = $expr->var;
			if (
				$factory !== null
				&& $receiver instanceof Variable
				&& is_string($receiver->name)
				&& ($receiver->name === $formName || isset($controlVars[$receiver->name]))
			) {
				$first = $expr->getRawArgs()[0] ?? null;
				$name = $first instanceof Node\Arg && $first->value instanceof String_ ? $first->value->value : null;

				return [
					'id' => $name !== null && $receiver->name === $formName ? 'name:' . $name : 'node:' . spl_object_id(
						$expr,
					),
					'name' => $name,
					'class' => $factory,
				];
			}

			$expr = $receiver;
		}

		if ($expr instanceof Variable && is_string($expr->name) && isset($buttonVars[$expr->name])) {
			return ['id' => $buttonVars[$expr->name], 'name' => null, 'class' => SubmitButton::class];
		}

		if (
			$expr instanceof ArrayDimFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === $formName
			&& $expr->dim instanceof String_
		) {
			return ['id' => 'name:' . $expr->dim->value, 'name' => $expr->dim->value, 'class' => SubmitButton::class];
		}

		return null;
	}

	/**
	 * @param array<string, string> $controlVars
	 * @return list<string>|null
	 */
	private static function scopeNames(Expr $scope, string $formName, array $controlVars): ?array
	{
		if (!$scope instanceof Array_) {
			return null;
		}

		$names = [];
		foreach ($scope->items as $item) {
			$named = self::controlName($item->value, $formName, $controlVars);
			if ($named === null) {
				return null;
			}

			$names[] = $named;
		}

		return $names;
	}

	/**
	 * @param array<string, string> $controlVars
	 */
	private static function controlName(Expr $expr, string $formName, array $controlVars): ?string
	{
		if (
			$expr instanceof ArrayDimFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === $formName
			&& $expr->dim instanceof String_
		) {
			return $expr->dim->value;
		}

		return $expr instanceof Variable && is_string($expr->name) ? $controlVars[$expr->name] ?? null : null;
	}

	private static function addedName(Expr $expr, string $formName): ?string
	{
		while ($expr instanceof MethodCall) {
			$first = $expr->getRawArgs()[0] ?? null;
			if (
				$expr->var instanceof Variable
				&& $expr->var->name === $formName
				&& $expr->name instanceof Identifier
				&& $first instanceof Node\Arg
				&& $first->value instanceof String_
			) {
				return $first->value->value;
			}

			$expr = $expr->var;
		}

		return null;
	}

	/**
	 * @param list<string> $names
	 */
	private static function outside(FormShape $shape, array $names, ScopedSubmitter $submitter): FormShape
	{
		$slots = $shape->getSlots();
		foreach ($slots as $name => $slot) {
			if (!in_array($name, $names, true)) {
				$slots[$name] = $slot->withScopedOutBy($submitter);
			}
		}

		$containers = $shape->getContainers();
		foreach ($containers as $name => $child) {
			if (!in_array($name, $names, true)) {
				$containers[$name] = self::outside($child, [], $submitter);
			}
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

}
