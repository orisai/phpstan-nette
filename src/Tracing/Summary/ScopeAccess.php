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
// or writing the scope (`extract()`, `compact()`, `get_defined_vars()`), a file included or code evaluated in it, which
// also reaches `$this`. What any local holds is handed to it; a local it may replace keeps what it held, which the
// statement was handed.
final class ScopeAccess
{

	public const LOCALS = 1;

	public const THIS = 2;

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
			} elseif ($node instanceof Include_ || $node instanceof Eval_) {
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

}
