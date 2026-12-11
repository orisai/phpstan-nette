<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule\Effects;

use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;

// The tracing core's variable effects of a body the read point asks about: a function-like's, or of statements no
// function-like holds (a file's or a namespace's top level, a closure's statements handed alone), which the core keeps
// on the list's first statement, so they live as long as the parsed file.
final class Bodies
{

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	public static function ofFunction(Node $node): VariableEffects
	{
		return VariableEffects::of($node);
	}

	/**
	 * @param array<Node> $stmts
	 */
	public static function ofStatements(array $stmts): ?VariableEffects
	{
		$list = [];
		foreach ($stmts as $stmt) {
			if ($stmt instanceof Stmt) {
				$list[] = $stmt;
			}
		}

		return $list === [] ? null : VariableEffects::ofStatements($list);
	}

}
