<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Tracing\Summary\BodyCollector;
use OriPhpstan\Nette\Tracing\Summary\MethodSummary;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;

// The statements and calls of a body that may name a template class or create a template: a statement whose
// expression is a method or static call, assigned or returned, a return, and every named method or static call,
// closures' included. Which of them does is judged for the class the body runs for (TemplateClassCandidates).
/**
 * @phpstan-type Sites array{leaves: list<array{Stmt, bool}>, calls: list<MethodCall|StaticCall>}
 *
 * @implements BodyCollector<Sites>
 */
final class TemplateClassSites implements BodyCollector
{

	public function id(): string
	{
		return self::class;
	}

	/**
	 * @return Sites
	 */
	public function collect(MethodSummary $summary): array
	{
		$leaves = [];
		foreach ($summary->getLeaves() as [$stmt, $conditional]) {
			$expr = $stmt instanceof Expression || $stmt instanceof Return_ ? $stmt->expr : null;
			if ($expr instanceof Assign) {
				$expr = $expr->expr;
			}

			if ($stmt instanceof Return_ || $expr instanceof MethodCall || $expr instanceof StaticCall) {
				$leaves[] = [$stmt, $conditional];
			}
		}

		$calls = [];
		foreach ($summary->getAllCalls() as $call) {
			if ($call->name instanceof Identifier) {
				$calls[] = $call;
			}
		}

		return ['leaves' => $leaves, 'calls' => $calls];
	}

}
