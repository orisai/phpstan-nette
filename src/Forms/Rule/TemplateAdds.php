<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Graph\RegisteringMethodName;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use function in_array;
use function strtolower;

/**
 * The components the code of a template adds, wherever in it.
 */
final class TemplateAdds
{

	private function __construct()
	{
	}

	/**
	 * Whether the code adds a component under the name, or one under a name it does not spell.
	 *
	 * @param array<Stmt> $fileStmts
	 * @param callable(Expr): bool $container whether an expression may be a container
	 */
	public static function mayName(array $fileStmts, string $name, callable $container): bool
	{
		return (new NodeFinder())->findFirst(
			$fileStmts,
			static function (Node $node) use ($name, $container): bool {
				$add = self::of($node);
				if ($add === null) {
					return false;
				}

				[$receiver, $added] = $add;

				return (!$added instanceof String_ || in_array($name, ComponentPath::split($added->value), true))
					&& $container($receiver);
			},
		) !== null;
	}

	/**
	 * @return array{Expr, Expr|null}|null the receiver and the name
	 */
	private static function of(Node $node): ?array
	{
		if ($node instanceof Assign) {
			return $node->var instanceof ArrayDimFetch ? [$node->var->var, $node->var->dim] : null;
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| $node->isPartialFunctionApplication()
			|| !RegisteringMethodName::matches($node->name->toString())
		) {
			return null;
		}

		$position = strtolower($node->name->toString()) === 'addcomponent' ? 1 : 0;

		return [$node->var, $node->getArgs()[$position]->value ?? null];
	}

}
