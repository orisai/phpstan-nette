<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Summary;

use PhpParser\Node;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use function in_array;
use function is_string;
use function strtolower;

// A statement reaching the locals of its body by other means than their names: a variable variable, a function reading
// or writing the scope (`extract()`, `compact()`, `get_defined_vars()`), code evaluated in it, which also reaches
// `$this`, and a file included in it, which reaches what its IncludeResolver answer says. What it reaches is handed to
// it; a local it may replace keeps what it held, which the statement was handed.
/**
 * @internal
 */
final class ScopeAccess
{

	public const LOCALS = 1;

	public const THIS = 2;

	public const INCLUDE = 4;

	public const FUNCTIONS = ['extract', 'compact', 'get_defined_vars', 'parse_str'];

	private function __construct()
	{
	}

	public static function of(Stmt $stmt): int
	{
		$access = 0;
		foreach (BodyNodes::find([$stmt], static fn (Node $node): bool => true, true) as $node) {
			if ($node instanceof Variable && !is_string($node->name)) {
				$access |= self::LOCALS;
			} elseif ($node instanceof Include_) {
				$access |= self::INCLUDE;
			} elseif ($node instanceof Eval_) {
				$access |= self::LOCALS | self::THIS;
			} elseif (
				$node instanceof FuncCall
				&& $node->name instanceof Name
				&& in_array(strtolower($node->name->toString()), self::FUNCTIONS, true)
			) {
				$access |= self::LOCALS;
			}
		}

		return $access;
	}

	/**
	 * @return list<Include_>
	 */
	public static function includes(Stmt $stmt): array
	{
		$includes = [];
		foreach (BodyNodes::find([$stmt], static fn (Node $node): bool => $node instanceof Include_, true) as $node) {
			if ($node instanceof Include_) {
				$includes[] = $node;
			}
		}

		return $includes;
	}

}
