<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\ValuesOrigin;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use function array_merge;
use function array_slice;
use function array_unshift;
use function count;
use function in_array;
use function strtolower;
use function substr;

/**
 * Whether the code holding a read of a form value has established that the control of the value exists, on the form
 * whose values are read: a guard of the control or of anything nested inside it (`isset($form['x'])`,
 * `isset($form['x']['child'])`, a checked `getComponent('x', false)`, an early return when missing — PHPStan's own
 * narrowing at the read), or a throwing read of it in a statement that certainly ran before the read
 * (`try { $form['x']; } catch (...) { return; }`). It removes only the cause "the control may not exist"; whether the
 * control is disabled, omitted or out of a validation scope is not proven by it.
 */
final class ControlExistence
{

	private ContainerModel $model;

	public function __construct(ContainerModel $model)
	{
		$this->model = $model;
	}

	/**
	 * @param PropertyFetch|NullsafePropertyFetch|ArrayDimFetch $read
	 */
	public function established(Expr $read, string $name, Scope $scope): bool
	{
		if (substr($scope->getFile(), -4) !== '.php') {
			return false;
		}

		$path = [$name];
		$values = $read->var;
		while (true) {
			if ($values instanceof PropertyFetch && $values->name instanceof Identifier) {
				array_unshift($path, $values->name->toString());
			} elseif ($values instanceof ArrayDimFetch && ComponentPath::offsetName($values->dim) !== null) {
				array_unshift($path, ComponentPath::offsetName($values->dim));
			} else {
				break;
			}

			$values = $values->var;
		}

		$form = (new ValuesOrigin($this->model))->formOf($values, $read, $scope);
		$function = $form === null ? null : $this->model->enclosingFunctionAt($read, $scope);
		if ($form === null || $function === null) {
			return false;
		}

		$root = self::printed($form);
		$nested = static function (Expr $node) use ($root, $path): bool {
			$chain = self::chain($node);

			return $chain !== null && $chain[0] === $root && array_slice($chain[1], 0, count($path)) === $path;
		};

		foreach ((new NodeFinder())->find(
			$function->getStmts() ?? [],
			static fn (Node $node): bool => $node instanceof Expr && $nested($node),
		) as $candidate) {
			$node = $candidate;
			while (($node instanceof ArrayDimFetch || $node instanceof MethodCall) && $nested($node)) {
				$guard = self::nameOf($node);
				if ($guard === null) {
					break;
				}

				if (ExistenceGuard::guarded($node->var, $guard, $scope)) {
					return true;
				}

				$node = $node->var;
			}
		}

		return ReadPoint::readBefore(
			$this->model->fileStatements($scope),
			$read,
			static fn (Expr $expr): bool => $nested($expr) && self::throws($expr),
		);
	}

	// The root spelling and the names of a chain of child reads by literal names, or null.

	/**
	 * @return array{string, list<string>}|null
	 */
	private static function chain(Expr $expr): ?array
	{
		$names = [];
		while ($expr instanceof ArrayDimFetch || $expr instanceof MethodCall) {
			$name = ComponentPath::offsetName(self::nameOf($expr));
			if ($name === null) {
				break;
			}

			$names = array_merge(ComponentPath::split($name), $names);
			$expr = $expr->var;
		}

		return $names === [] ? null : [self::printed($expr), $names];
	}

	/**
	 * @param ArrayDimFetch|MethodCall $expr
	 */
	private static function nameOf(Expr $expr): ?Expr
	{
		if ($expr instanceof ArrayDimFetch) {
			return ComponentPath::offsetName($expr->dim) === null ? null : $expr->dim;
		}

		if (
			!$expr->name instanceof Identifier
			|| !in_array(strtolower($expr->name->toString()), ['getcomponent', 'offsetget'], true)
			|| $expr->isFirstClassCallable()
		) {
			return null;
		}

		$first = $expr->getArgs()[0]->value ?? null;

		return $first instanceof String_
			|| ($expr->name->toLowerString() === 'offsetget' && ComponentPath::offsetName($first) !== null)
			? $first
			: null;
	}

	private static function throws(Expr $read): bool
	{
		if (
			!$read instanceof MethodCall
			|| !$read->name instanceof Identifier
			|| $read->name->toLowerString() !== 'getcomponent'
		) {
			return true;
		}

		$throw = $read->getArgs()[1]->value ?? null;

		return $throw === null || ($throw instanceof Expr\ConstFetch && strtolower(
			$throw->name->toString(),
		) === 'true');
	}

	private static function printed(Expr $expr): string
	{
		return (new Standard())->prettyPrintExpr($expr);
	}

}
