<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Trace\Facts\Assumptions;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use function count;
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

		$assign = self::assignAt($this->model, $values, $read, $scope);
		if ($assign !== null) {
			return self::isValuesCall($assign->expr, $array)
				&& self::sameBetween($this->model, $assign->expr->var, $assign, $read, $scope)
				? $this->model->resolveFormShapeFromExpression($assign->expr->var, $scope)
				: null;
		}

		return self::parameterAt($this->model, $values, $read, $scope)
			? $this->model->resolveEventCallbackFormShape($values, $scope)
			: null;
	}

	/**
	 * Whether the expression gives the values of a form: a getValues() call, the variable it was last assigned to
	 * before the read, or the values parameter of an event handler.
	 */
	public function isFormValues(Expr $values, Expr $read, Scope $scope, bool $array): bool
	{
		if (self::isValuesCall($values, $array)) {
			return true;
		}

		if (!$values instanceof Variable || !is_string($values->name)) {
			return false;
		}

		$assign = self::assignAt($this->model, $values, $read, $scope);
		if ($assign !== null) {
			return self::isValuesCall($assign->expr, $array);
		}

		return self::parameterAt($this->model, $values, $read, $scope)
			&& $this->model->resolveEventCallbackFormShape($values, $scope) !== null;
	}

	/**
	 * The form whose values a read reads, as the code spells it: the getValues() receiver, also through the variable
	 * holding its result, or the handler's first parameter; its variable is not changed between the values and the read.
	 */
	public function formOf(Expr $values, Expr $read, Scope $scope): ?Expr
	{
		if (self::isAnyValuesCall($values)) {
			return $values->var;
		}

		if (!$values instanceof Variable || !is_string($values->name)) {
			return null;
		}

		$assign = self::assignAt($this->model, $values, $read, $scope);
		if ($assign !== null) {
			return self::isAnyValuesCall($assign->expr)
				&& self::sameBetween($this->model, $assign->expr->var, $assign, $read, $scope)
				? $assign->expr->var
				: null;
		}

		$function = $this->model->enclosingFunctionAt($read, $scope);
		$first = $function === null ? null : ($function->getParams()[0]->var ?? null);
		if (
			!$first instanceof Variable
			|| !is_string($first->name)
			|| $first->name === $values->name
			|| !self::parameterAt($this->model, $values, $read, $scope)
			|| !self::parameterAt($this->model, $first, $read, $scope)
		) {
			return null;
		}

		return $first;
	}

	/**
	 * The assignment of the whole variable that is the only write of it that may reach the read.
	 */
	public static function assignAt(ContainerModel $model, Variable $variable, Expr $read, Scope $scope): ?Assign
	{
		$writes = self::writesAt($model, $variable, $read, $scope);
		if ($writes === null || count($writes) !== 1) {
			return null;
		}

		$node = $writes[0]->getPoint()->getNode();

		return $writes[0]->getKind() === VariableEffect::WRITE
			&& $writes[0]->getReason()->is(Reason::ASSIGN)
			&& $node instanceof Assign
			&& $node->var instanceof Variable
			? $node
			: null;
	}

	/**
	 * Whether the variable certainly holds at the read what its parameter was given.
	 */
	public static function parameterAt(ContainerModel $model, Variable $variable, Expr $read, Scope $scope): bool
	{
		$writes = self::writesAt($model, $variable, $read, $scope);

		return $writes !== null && count($writes) === 1 && $writes[0]->getReason()->is(Reason::PARAMETER);
	}

	/**
	 * The writes of the variable that may be the last before the read, null when others may be too.
	 *
	 * @return list<VariableEffect>|null
	 */
	private static function writesAt(ContainerModel $model, Variable $variable, Expr $read, Scope $scope): ?array
	{
		$body = self::bodyAt($model, $read, $scope);
		if ($body === null || !is_string($variable->name)) {
			return null;
		}

		$writes = $body->flow()->reachingWrites(
			$read,
			$variable->name,
			self::assumptions($model, $body, $variable->name, $scope),
		);

		return $writes->getPartial() === [] && $writes->getUndefined() === Tier::NEVER ? $writes->getEffects() : null;
	}

	private static function bodyAt(ContainerModel $model, Expr $read, Scope $scope): ?VariableEffects
	{
		$function = $model->enclosingFunctionAt($read, $scope);
		if (!$function instanceof ClassMethod && !$function instanceof Function_ && !$function instanceof Closure
			&& !$function instanceof ArrowFunction) {
			return null;
		}

		$body = VariableEffects::of($function);

		return $body->flow()->knows($read) ? $body : null;
	}

	/**
	 * Whether the expression gives the same object when $to runs as it gave when $from ran: its variable is not rebound
	 * between them, and for a chain nothing writes through it and no call runs.
	 */
	public static function sameBetween(ContainerModel $model, Expr $expr, Expr $from, Expr $to, Scope $scope): bool
	{
		$root = $expr;
		while ($root instanceof ArrayDimFetch || $root instanceof MethodCall || $root instanceof PropertyFetch) {
			$root = $root->var;
		}

		$chain = $root !== $expr;
		if (
			!$root instanceof Variable
			|| !self::variableKeptBetween($model, $root, $chain, $from, $to, $scope)
		) {
			return false;
		}

		$body = $chain ? self::bodyAt($model, $to, $scope) : null;
		if ($body === null) {
			return true;
		}

		$flow = $body->flow();
		foreach ($body->calls() as $call) {
			if (
				$flow->reaches($from, $call->getNode()) !== Tier::NEVER
				&& $flow->reaches($call->getNode(), $to) !== Tier::NEVER
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether no variable the expression reads is rebound between $from and $to, nor an item of an array it reads.
	 */
	public static function variablesKeptBetween(
		ContainerModel $model,
		Expr $expr,
		Expr $from,
		Expr $to,
		Scope $scope
	): bool
	{
		foreach ((new NodeFinder())->findInstanceOf($expr, Variable::class) as $variable) {
			if (
				$variable->name !== 'this'
				&& !self::variableKeptBetween(
					$model,
					$variable,
					!$scope->getType($variable)->isObject()->yes(),
					$from,
					$to,
					$scope,
				)
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param bool $through whether a write into its value counts too
	 */
	private static function variableKeptBetween(
		ContainerModel $model,
		Variable $variable,
		bool $through,
		Expr $from,
		Expr $to,
		Scope $scope
	): bool
	{
		$body = self::bodyAt($model, $to, $scope);

		return $body !== null
			&& is_string($variable->name)
			&& $body->flow()->knows($from)
			&& $body->flow()->changedBetween(
				$from,
				$to,
				$variable->name,
				$through,
				self::assumptions($model, $body, $variable->name, $scope),
			) === Tier::NEVER;
	}

	private static function assumptions(
		ContainerModel $model,
		VariableEffects $body,
		string $name,
		Scope $scope
	): Assumptions
	{
		return $model->getPassedArguments()->assumptions(
			$body,
			$name,
			$scope->getClassReflection(),
			static function (): void {
			},
		);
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

	/**
	 * @phpstan-assert-if-true MethodCall $expr
	 */
	private static function isValuesCall(Expr $expr, bool $array): bool
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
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
