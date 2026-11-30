<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule\Effects;

use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use function array_key_first;
use function array_key_last;
use function array_values;
use function count;
use function is_array;

// The tracing core's variable effects of a body the read point asks about: a function-like's, or of statements no
// function-like holds (a file's or a namespace's top level, a closure's statements handed alone), computed as the body
// of a function named `{main}` kept on the list's first node, so they live as long as the parsed file.
final class Bodies
{

	private const ATTRIBUTE = 'orisaiNetteReadPointBody';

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
		if ($stmts === []) {
			return null;
		}

		$first = $stmts[array_key_first($stmts)];
		$last = $stmts[array_key_last($stmts)];
		$known = $first->getAttribute(self::ATTRIBUTE);
		$known = is_array($known) ? $known : [];
		foreach ($known as [$knownLast, $knownCount, $main]) {
			if ($knownLast === $last && $knownCount === count($stmts)) {
				return VariableEffects::of($main);
			}
		}

		$list = [];
		foreach (array_values($stmts) as $stmt) {
			if ($stmt instanceof Stmt) {
				$list[] = $stmt;
			}
		}

		$main = new Function_(new Identifier('{main}'), ['stmts' => $list]);
		$known[] = [$last, count($stmts), $main];
		$first->setAttribute(self::ATTRIBUTE, $known);

		return VariableEffects::of($main);
	}

}
