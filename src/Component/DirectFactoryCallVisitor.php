<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeVisitorAbstract;
use function strtolower;

/**
 * Marks the values a statement adds to a container explicitly (an element write, addComponent(), offsetSet()) with the
 * receiver they are added to, and the arguments of is_callable(), which calls nothing.
 */
final class DirectFactoryCallVisitor extends NodeVisitorAbstract
{

	public const AddedTo = 'oriDirectFactoryAddedTo';

	public const OnlyChecked = 'oriDirectFactoryOnlyChecked';

	private const VALUE_ARGUMENTS = ['addcomponent' => [0, 'component'], 'offsetset' => [1, 'component']];

	public function enterNode(Node $node): ?Node
	{
		if (!$node instanceof Expr) {
			return null;
		}

		if ($node instanceof Assign && $node->var instanceof ArrayDimFetch) {
			self::mark($node->expr, $node->var->var);

			return null;
		}

		if ($node instanceof FuncCall) {
			if (
				$node->name instanceof Name
				&& $node->name->toLowerString() === 'is_callable'
				&& !$node->isPartialFunctionApplication()
			) {
				foreach ($node->getArgs() as $arg) {
					$arg->value->setAttribute(self::OnlyChecked, true);
				}
			}

			return null;
		}

		if (
			!($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			|| !$node->name instanceof Identifier
		) {
			return null;
		}

		$value = self::VALUE_ARGUMENTS[strtolower($node->name->name)] ?? null;
		$arg = $value === null || $node->isPartialFunctionApplication()
			? null
			: self::argument($node->getArgs(), $value[0], $value[1]);
		if ($arg === null) {
			return null;
		}

		if ($node instanceof StaticCall) {
			if ($node->class instanceof Name && $node->class->isSpecialClassName()) {
				self::mark($arg->value, new Variable('this'));
			}

			return null;
		}

		self::mark($arg->value, $node->var);

		return null;
	}

	/**
	 * @param array<Arg> $args
	 */
	private static function argument(array $args, int $position, string $name): ?Arg
	{
		foreach ($args as $index => $arg) {
			if ($arg->unpack) {
				return null;
			}

			if ($arg->name === null ? $index === $position : $arg->name->toString() === $name) {
				return $arg;
			}
		}

		return null;
	}

	private static function mark(Expr $value, Expr $receiver): void
	{
		while ($value instanceof Assign) {
			$value->setAttribute(self::AddedTo, $receiver);
			$value = $value->expr;
		}

		$value->setAttribute(self::AddedTo, $receiver);
	}

}
