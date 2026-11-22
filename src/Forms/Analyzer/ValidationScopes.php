<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use function in_array;
use function is_string;

// A submit button's `setValidationScope([...])`: when the button submits, Nette validates the controls of the scope only,
// and getValues() reads only them (`Container::getValues()` takes the submitter's scope). A control outside the scope
// of a button the builder sets one on may be missing from the values: its omission is "maybe".
final class ValidationScopes
{

	private const BUTTON_FACTORIES = ['addsubmit', 'addbutton', 'addimagebutton', 'addimage'];

	/**
	 * @param array<Node\Stmt> $stmts
	 */
	public static function apply(FormShape $shape, array $stmts, string $formName): FormShape
	{
		$finder = new NodeFinder();
		$controlVars = [];
		foreach ($finder->findInstanceOf($stmts, Assign::class) as $assign) {
			$name = $assign->var instanceof Variable && is_string($assign->var->name) ? $assign->var->name : null;
			$added = $name === null ? null : self::addedName($assign->expr, $formName);
			if ($added !== null) {
				$controlVars[$name] = $added;
			}
		}

		$scopes = [];
		foreach ($finder->findInstanceOf($stmts, MethodCall::class) as $call) {
			$scope = $call->getRawArgs()[0] ?? null;
			if (
				!$call->name instanceof Identifier
				|| $call->name->toLowerString() !== 'setvalidationscope'
				|| !$scope instanceof Node\Arg
				|| !self::isButtonOf($call->var, $formName, $controlVars)
			) {
				continue;
			}

			if ($scope->value instanceof ConstFetch && $scope->value->name->toLowerString() === 'null') {
				continue;
			}

			if (!$scope->value instanceof Array_) {
				return self::everyControlMaybe($shape);
			}

			$names = [];
			foreach ($scope->value->items as $item) {
				$named = self::controlName($item->value, $formName, $controlVars);
				if ($named === null) {
					return self::everyControlMaybe($shape);
				}

				$names[] = $named;
			}

			$scopes[] = $names;
		}

		foreach ($scopes as $names) {
			$shape = self::outside($shape, $names);
		}

		return $shape;
	}

	/**
	 * @param array<string, string> $controlVars
	 */
	private static function isButtonOf(Expr $expr, string $formName, array $controlVars): bool
	{
		while ($expr instanceof MethodCall) {
			if (
				$expr->name instanceof Identifier
				&& in_array($expr->name->toLowerString(), self::BUTTON_FACTORIES, true)
				&& $expr->var instanceof Variable
				&& $expr->var->name === $formName
			) {
				return true;
			}

			$expr = $expr->var;
		}

		return ($expr instanceof Variable && is_string($expr->name) && isset($controlVars[$expr->name]))
			|| self::controlName($expr, $formName, $controlVars) !== null;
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
	private static function outside(FormShape $shape, array $names): FormShape
	{
		$slots = $shape->getSlots();
		foreach ($slots as $name => $slot) {
			if (!in_array($name, $names, true)) {
				$slots[$name] = $slot->withOmissionMaybe();
			}
		}

		$containers = $shape->getContainers();
		foreach ($containers as $name => $child) {
			if (!in_array($name, $names, true)) {
				$containers[$name] = self::everyControlMaybe($child);
			}
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

	private static function everyControlMaybe(FormShape $shape): FormShape
	{
		return self::outside($shape, []);
	}

}
