<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitorAbstract;

/**
 * Marks the reads judged as a part of what is done with them: an argument with its call, a written or removed element
 * with the write, a value assigned to a variable with the uses of the variable.
 */
final class JudgedReadNodeVisitor extends NodeVisitorAbstract
{

	private const JUDGED = 'oriNetteReadJudged';

	private const ASSIGNED = 'oriNetteReadAssigned';

	public function enterNode(Node $node): ?Node
	{
		if ($node instanceof Assign) {
			if ($node->var instanceof Variable) {
				if (self::isRead($node->expr)) {
					$node->expr->setAttribute(self::ASSIGNED, $node->var);
				}
			} elseif ($node->var instanceof ArrayDimFetch) {
				$node->var->setAttribute(self::JUDGED, true);
				if ($node->var->var instanceof PropertyFetch) {
					$node->var->var->setAttribute(self::JUDGED, true);
				}
			} elseif ($node->var instanceof PropertyFetch) {
				$node->var->setAttribute(self::JUDGED, true);
			}
		} elseif ($node instanceof Unset_) {
			foreach ($node->vars as $var) {
				$var->setAttribute(self::JUDGED, true);
			}
		} elseif ($node instanceof CallLike && !$node->isPartialFunctionApplication()) {
			foreach ($node->getArgs() as $arg) {
				if (!$arg->unpack && self::isRead($arg->value)) {
					$arg->value->setAttribute(self::JUDGED, true);
				}
			}
		}

		return null;
	}

	/**
	 * Whether a call, a read or a write around the expression is the one to judge.
	 */
	public static function isJudged(Expr $expr): bool
	{
		return self::isWritten($expr) || $expr->getAttribute(ReadFollowUpNodeVisitor::ATTRIBUTE) !== null;
	}

	/**
	 * Whether the expression is written, removed or handed over.
	 */
	public static function isWritten(Expr $expr): bool
	{
		return $expr->getAttribute(self::JUDGED) === true;
	}

	/**
	 * The variable the read is assigned to.
	 */
	public static function assignedTo(Expr $read): ?Variable
	{
		$variable = $read->getAttribute(self::ASSIGNED);

		return $variable instanceof Variable ? $variable : null;
	}

	private static function isRead(Expr $expr): bool
	{
		return $expr instanceof ArrayDimFetch || $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall;
	}

}
