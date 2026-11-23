<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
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
