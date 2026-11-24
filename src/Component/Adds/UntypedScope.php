<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use function array_pop;
use function in_array;
use function is_array;
use function is_string;

// A body whose variables code reaches in a way PHPStan does not model, so its types of them may be wrong: extract(),
// a variable variable, eval(), parse_str() without a target, get_defined_vars(), and in a function-like an include of a
// script sharing its variables. The top level of a script is typed although it may include others or be included:
// the types PHPStan gives its variables are trusted (ruling of 2026-11-24), a `mixed` one being any object.
final class UntypedScope
{

	private const FUNCTIONS = ['extract', 'get_defined_vars'];

	private function __construct()
	{
	}

	/**
	 * @param array<Node> $statements
	 */
	public static function isTypedScript(array $statements): bool
	{
		return !self::reaches($statements, false);
	}

	/**
	 * @param array<Node> $statements
	 */
	public static function isTypedBody(array $statements): bool
	{
		return !self::reaches($statements, true);
	}

	/**
	 * @param array<Node> $statements
	 */
	private static function reaches(array $statements, bool $includes): bool
	{
		$stack = $statements;
		while ($stack !== []) {
			$node = array_pop($stack);
			if (!$node instanceof Node || $node instanceof ClassLike || $node instanceof Function_) {
				continue;
			}

			if (
				$node instanceof Eval_
				|| ($includes && $node instanceof Include_)
				|| ($node instanceof Variable && !is_string($node->name))
				|| ($node instanceof FuncCall && $node->name instanceof Name && self::reachesVariables($node))
			) {
				return true;
			}

			foreach ($node->getSubNodeNames() as $subName) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$subName;
				if ($sub instanceof Node) {
					$stack[] = $sub;
				} elseif (is_array($sub)) {
					foreach ($sub as $item) {
						$stack[] = $item;
					}
				}
			}
		}

		return false;
	}

	private static function reachesVariables(FuncCall $call): bool
	{
		$name = $call->name instanceof Name ? $call->name->toLowerString() : '';
		if (in_array($name, self::FUNCTIONS, true)) {
			return true;
		}

		if ($name !== 'parse_str') {
			return false;
		}

		$arguments = 0;
		foreach ($call->getRawArgs() as $arg) {
			if (!$arg instanceof Arg || $arg->unpack) {
				return true;
			}

			$arguments++;
		}

		return $arguments < 2;
	}

}
