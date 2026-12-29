<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use function in_array;
use function is_array;

/**
 * Calls of callables other code gave the class.
 */
final class Callbacks
{

	private Bindings $bindings;

	private ComponentScopes $scopes;

	public function __construct(Bindings $bindings, ComponentScopes $scopes)
	{
		$this->bindings = $bindings;
		$this->scopes = $scopes;
	}

	/**
	 * Whether the call gives its argument to a callable other than one the code around writes itself.
	 *
	 * @param int|string $argument
	 */
	public function isGiven(Expr\CallLike $call, $argument, Scope $scope): bool
	{
		if ($call instanceof FuncCall) {
			if ($call->name instanceof Expr) {
				return !$this->isOwn($call->name, $scope);
			}

			$callable = ActionSites::arguments($call)[0] ?? null;

			return $argument !== 0
				&& $callable !== null
				&& in_array($call->name->toLowerString(), ['call_user_func', 'call_user_func_array'], true)
				&& !$this->isOwn($callable, $scope);
		}

		if (!$call instanceof MethodCall || !$call->name instanceof Identifier) {
			return false;
		}

		$name = $call->name->toString();
		if ($call->name->toLowerString() === '__invoke') {
			return !$this->isOwn($call->var, $scope);
		}

		$class = Positions::actorOf($scope);

		return MemberActions::isEvent($name)
			&& $call->var instanceof Variable
			&& $call->var->name === 'this'
			&& $class !== null
			&& !$class->hasNativeMethod($name)
			&& $this->scopes->offersProperty($class, $name);
	}

	private function isOwn(Expr $callable, Scope $scope): bool
	{
		if ($callable instanceof Closure || $callable instanceof ArrowFunction) {
			return true;
		}

		if ($callable instanceof MethodCall) {
			return $callable->isFirstClassCallable();
		}

		if ($callable instanceof Array_) {
			$object = $callable->items[0] ?? null;

			return $object !== null && $object->value instanceof Variable && $object->value->name === 'this';
		}

		$bound = $callable instanceof Variable ? $this->bindings->at($scope)->of($callable) : null;
		foreach (is_array($bound) ? $bound : [] as $value) {
			if (!$value instanceof Closure && !$value instanceof ArrowFunction) {
				return false;
			}
		}

		return is_array($bound);
	}

}
