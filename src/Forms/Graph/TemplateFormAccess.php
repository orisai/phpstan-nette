<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use function in_array;
use function is_string;
use function stripos;
use function strtolower;

/**
 * Whether a method may change a form another method handed to the template of the control: takes one from a template
 * variable, or hands the template on.
 */
final class TemplateFormAccess
{

	private const NAME = 'template';

	private function __construct()
	{
	}

	/**
	 * Whether a body names a template: one that does not hands a form to none.
	 *
	 * @param ClassMethod|Function_ $body
	 */
	public static function namesTemplate($body): bool
	{
		return (new NodeFinder())->findFirst([$body], static function (Node $node): bool {
			if ($node instanceof Variable) {
				$name = $node->name;
			} else {
				$name = $node instanceof Identifier || $node instanceof Name ? $node->toString() : null;
			}

			return is_string($name) && stripos($name, self::NAME) !== false;
		}) !== null;
	}

	public static function mayChange(ClassMethod $method): bool
	{
		$nodes = (new NodeFinder())->find($method->getStmts() ?? [], static fn (): bool => true);
		$locals = [self::NAME => true];
		foreach ($nodes as $node) {
			if (
				$node instanceof Assign
				&& $node->var instanceof Variable
				&& is_string($node->var->name)
				&& self::isTemplate($node->expr, $locals)
			) {
				$locals[$node->var->name] = true;
			}
		}

		foreach ($nodes as $node) {
			foreach (self::taken($node) as $value) {
				if (
					self::isTemplate($value, $locals)
						? !$node instanceof Assign && !$node instanceof MethodCall && !$node instanceof NullsafeMethodCall
						: $value instanceof PropertyFetch && self::isTemplate($value->var, $locals)
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The values a node may change or hands on.
	 *
	 * @return list<Expr>
	 */
	private static function taken(Node $node): array
	{
		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			return $node->name instanceof Identifier && PropertyFormAccess::isReading($node->name->toString())
				? []
				: [$node->var];
		}

		if ($node instanceof ArrayDimFetch) {
			return [$node->var];
		}

		if ($node instanceof Assign || $node instanceof AssignRef) {
			return [$node->expr];
		}

		if ($node instanceof Arg || $node instanceof ArrayItem) {
			return [$node->value];
		}

		return $node instanceof Return_ && $node->expr !== null ? [$node->expr] : [];
	}

	/**
	 * @param array<string, true> $locals
	 */
	private static function isTemplate(Expr $expr, array $locals): bool
	{
		if ($expr instanceof Variable) {
			return is_string($expr->name) && isset($locals[$expr->name]);
		}

		return $expr instanceof PropertyFetch
			? $expr->name instanceof Identifier && $expr->name->toString() === self::NAME
			: $expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& in_array(strtolower($expr->name->toString()), ['gettemplate', 'createtemplate'], true);
	}

}
