<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use function in_array;
use function is_string;

/**
 * The form shape of the values a read reads: a getValues() call, a variable it was last assigned to before the read,
 * or the values parameter of an event handler.
 */
final class ValuesOrigin
{

	private ContainerModel $model;

	public function __construct(ContainerModel $model)
	{
		$this->model = $model;
	}

	public function shape(Expr $values, Expr $read, Scope $scope, bool $array): ?FormShape
	{
		if (self::isValuesCall($values, $array)) {
			return $this->model->resolveFormShapeFromExpression($values->var, $scope);
		}

		if (!$values instanceof Variable || !is_string($values->name)) {
			return null;
		}

		$last = self::lastAssignBefore($this->model, $values, $read, $scope);
		if ($last !== null) {
			return self::isValuesCall($last->expr, $array)
				? $this->model->resolveFormShapeFromExpression($last->expr->var, $scope)
				: null;
		}

		return $this->model->resolveEventCallbackFormShape($values, $scope);
	}

	/**
	 * The form whose values a read reads, spelled as the code spells it where the read can name it: the receiver of a
	 * getValues() call, also through the variable it was last assigned to, or the first parameter of the handler whose
	 * later parameter the values are. Its variable must not be written between the values and the read, so a guard on
	 * that spelling is a guard on that form.
	 */
	public function formOf(Expr $values, Expr $read, Scope $scope): ?Expr
	{
		if (self::isAnyValuesCall($values)) {
			return $values->var;
		}

		if (!$values instanceof Variable || !is_string($values->name)) {
			return null;
		}

		$function = $this->model->enclosingFunctionAt($read, $scope);
		if ($function === null) {
			return null;
		}

		$last = self::lastAssignBefore($this->model, $values, $read, $scope);
		if ($last !== null) {
			return self::isAnyValuesCall($last->expr)
				&& !self::writtenBetween($function, $last->expr->var, $last->getEndFilePos(), $read->getStartFilePos())
				? $last->expr->var
				: null;
		}

		$params = $function->getParams();
		$first = $params[0]->var ?? null;
		if (!$first instanceof Variable || !is_string($first->name) || $first->name === $values->name) {
			return null;
		}

		foreach ($params as $param) {
			if (
				$param->var instanceof Variable
				&& $param->var->name === $values->name
				&& !self::writtenBetween($function, $first, 0, $read->getStartFilePos())
			) {
				return $first;
			}
		}

		return null;
	}

	// A write of the variable the expression is rooted at, in the function, ending between the two positions.
	private static function writtenBetween(FunctionLike $function, Expr $expr, int $from, int $to): bool
	{
		while ($expr instanceof ArrayDimFetch || $expr instanceof MethodCall || $expr instanceof PropertyFetch) {
			$expr = $expr->var;
		}

		if (!$expr instanceof Variable || !is_string($expr->name)) {
			return true;
		}

		$name = $expr->name;
		if ($name === 'this') {
			return false;
		}

		return (new NodeFinder())->findFirst(
			$function->getStmts() ?? [],
			static fn (Node $node): bool => (
				($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp)
					&& !$node->var instanceof ArrayDimFetch
					&& (new NodeFinder())->findFirst(
						$node->var,
						static fn (Node $inner): bool => $inner instanceof Variable && $inner->name === $name,
					) !== null
					&& $node->getEndFilePos() > $from
					&& $node->getStartFilePos() < $to
				) || ($node instanceof Closure && self::capturesByReference($node, $name)),
		) !== null;
	}

	private static function capturesByReference(Closure $closure, string $name): bool
	{
		foreach ($closure->uses as $use) {
			if ($use->byRef && $use->var->name === $name) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @phpstan-assert-if-true MethodCall $expr
	 */
	private static function isAnyValuesCall(Expr $expr): bool
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& in_array($expr->name->toLowerString(), ['getvalues', 'getuntrustedvalues', 'getunsafevalues'], true);
	}

	// The last assignment to the variable that ends before the read, in the function holding the read.
	public static function lastAssignBefore(
		ContainerModel $model,
		Variable $variable,
		Expr $read,
		Scope $scope
	): ?Assign
	{
		$function = $model->enclosingFunctionAt($read, $scope);
		if ($function === null) {
			return null;
		}

		$last = null;
		foreach ((new NodeFinder())->findInstanceOf($function->getStmts() ?? [], Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& $assign->var->name === $variable->name
				&& $assign->getEndFilePos() < $read->getStartFilePos()
				&& ($last === null || $assign->getStartFilePos() > $last->getStartFilePos())
			) {
				$last = $assign;
			}
		}

		return $last;
	}

	/**
	 * @phpstan-assert-if-true MethodCall $expr
	 */
	private static function isValuesCall(Expr $expr, bool $array): bool
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array($expr->name->toLowerString(), ['getvalues', 'getuntrustedvalues', 'getunsafevalues'], true)
		) {
			return false;
		}

		$first = $expr->getArgs()[0]->value ?? null;
		$asArray = ($first instanceof String_ && $first->value === 'array')
			|| ($first instanceof ConstFetch && $first->name->toLowerString() === 'true');

		return $array ? $asArray : $first === null;
	}

}
