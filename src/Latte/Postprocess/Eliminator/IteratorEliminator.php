<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess\Eliminator;

use OriPhpstan\Nette\Latte\Postprocess\ImplicitBindingPruner;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;
use function array_intersect_key;
use function array_merge;
use function array_values;
use function count;
use function spl_object_id;

final class IteratorEliminator extends EliminatorVisitor
{

	/** The CachingIterator class {foreach} instantiates. */
	public const ROLE_CACHING_ITERATOR = 'cachingIterator';

	/** The n:foreach $iterations counter Latte 2 keeps next to the iterator. */
	public const ROLE_ITERATIONS_VAR = 'iterationsVar';

	private const ITERATOR_TEMP = "\u{29F}_it";

	private const ITERATOR_VAR = 'iterator';

	private const LOOP_ITERATOR_VAR = 'latteIterator';

	private const MARKER_ITERATOR_NEW = 'iteratorEliminator.iteratorNew';

	private const LINE_ATTRIBUTES = ['startLine' => true, 'endLine' => true];

	public function describePattern(): string
	{
		return 'foreach ($iterator = $ʟ_it = new CachingIterator(EXPR, $ʟ_it ?? null) as ...) -> '
			. '$iterator = new CachingIterator([]); [$latteIterator = new CachingIterator([]) where the loop or its else '
			. 'calls $ʟ_it->method(), renamed to $latteIterator;] foreach (EXPR as ...); drop '
			. '$iterator = $ʟ_it = $ʟ_it->getParent() restores; flatten the block a jump out of an else is printed in'
			. ($this->patterns()->has(
				self::ROLE_ITERATIONS_VAR,
			) ? '; mark the $iterations counters around every foreach' : '')
			. ': ' . $this->patterns()->describe();
	}

	/**
	 * @return array<Stmt>|int|null
	 */
	public function leaveNode(Node $node)
	{
		if ($node instanceof If_ && count($node->stmts) === 1 && $node->stmts[0] instanceof Block) {
			$node->stmts = $node->stmts[0]->stmts;
		}

		self::normalizeStatementList($node, fn (array $stmts): array => $this->normalizeStmts($stmts));

		if ($node instanceof Foreach_) {
			return $this->rewriteWrappedForeach($node);
		}

		if ($node instanceof Expression && $this->isIteratorRestore($node->expr)) {
			return NodeVisitor::REMOVE_NODE;
		}

		if (
			$node instanceof MethodCall
			&& $this->isVariableNamed($node->var, self::ITERATOR_TEMP)
			&& !($node->name instanceof Node\Identifier && $node->name->toString() === 'getParent')
		) {
			$node->var = new Variable(self::LOOP_ITERATOR_VAR, $node->var->getAttributes());
		}

		return null;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private function rewriteWrappedForeach(Foreach_ $node): ?array
	{
		$expr = $this->unwrapCachingIteratorExpr($node->expr);
		if ($expr === null) {
			return null;
		}

		// The stub types neither the iterator's keys nor its values, so the hoist takes an empty array: EXPR is analysed
		// once, by the foreach, and a value the foreach rejects is not reported again as the constructor's argument.
		$attributes = array_intersect_key($node->getAttributes(), self::LINE_ATTRIBUTES);
		$iteratorAssign = $this->hoist(self::ITERATOR_VAR, $attributes);
		$foreach = new Foreach_($expr, $node->valueVar, [
			'keyVar' => $node->keyVar,
			'byRef' => $node->byRef,
			'stmts' => $node->stmts,
		], $attributes);

		return [$iteratorAssign, $foreach];
	}

	private function unwrapCachingIteratorExpr(Expr $expr): ?Expr
	{
		if (!$expr instanceof Assign || !$this->isVariableNamed($expr->var, self::ITERATOR_VAR)) {
			return null;
		}

		$inner = $expr->expr;
		if (!$inner instanceof Assign || !$this->isVariableNamed($inner->var, self::ITERATOR_TEMP)) {
			return null;
		}

		$new = $inner->expr;
		if (!$new instanceof New_ || !$this->isCachingIteratorClass($new)) {
			return null;
		}

		if (count($new->args) !== 2 || !$new->args[0] instanceof Arg || !$new->args[1] instanceof Arg) {
			return null;
		}

		if (!$this->isIteratorTempCoalesceNull($new->args[1]->value)) {
			return null;
		}

		return $new->args[0]->value;
	}

	private function isCachingIteratorClass(New_ $new): bool
	{
		return $new->class instanceof Node\Name
			&& $new->class->toString() === $this->patterns()->name(self::ROLE_CACHING_ITERATOR);
	}

	private function isIteratorTempCoalesceNull(Expr $expr): bool
	{
		return $expr instanceof Coalesce
			&& $this->isVariableNamed($expr->left, self::ITERATOR_TEMP)
			&& $expr->right instanceof Node\Expr\ConstFetch
			&& $expr->right->name->toString() === 'null';
	}

	private function isIteratorRestore(Expr $expr): bool
	{
		if (!$expr instanceof Assign || !$this->isVariableNamed($expr->var, self::ITERATOR_VAR)) {
			return false;
		}

		$inner = $expr->expr;
		if (!$inner instanceof Assign || !$this->isVariableNamed($inner->var, self::ITERATOR_TEMP)) {
			return false;
		}

		return $inner->expr instanceof MethodCall
			&& $this->isVariableNamed($inner->expr->var, self::ITERATOR_TEMP)
			&& $inner->expr->name instanceof Node\Identifier
			&& $inner->expr->name->toString() === 'getParent'
			&& count($inner->expr->args) === 0;
	}

	private function isPostIncVariable(Expr $expr, string $name): bool
	{
		return $expr instanceof PostInc && $this->isVariableNamed($expr->var, $name);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private function normalizeStmts(array $stmts): array
	{
		$stmts = $this->hoistIteratorTemps($stmts);
		if (!$this->patterns()->has(self::ROLE_ITERATIONS_VAR)) {
			return $stmts;
		}

		$count = count($stmts);
		for ($i = 0; $i < $count; $i++) {
			if (!$stmts[$i] instanceof Expression || !$this->isIterationsReset($stmts[$i])) {
				continue;
			}

			$loopIndex = $i + 1;
			while (isset($stmts[$loopIndex]) && $this->isMarkedIteratorNew($stmts[$loopIndex])) {
				$loopIndex++;
			}

			$loop = $stmts[$loopIndex] ?? null;
			if (!$loop instanceof Foreach_ || !$this->markTrailingIncrement($loop->stmts)) {
				continue;
			}

			$stmts[$i]->expr->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_COUNTER);
			$else = $stmts[$loopIndex + 1] ?? null;
			if ($else instanceof If_ && $this->isIteratorEmptyCheck($else->cond)) {
				$this->markTrailingIncrement($else->stmts);
			}
		}

		return $stmts;
	}

	/**
	 * Hoists the $ʟ_it temp Latte 3.0.29 and 3.1.11 call the loop tags' methods on as $latteIterator, assigned beside
	 * $iterator in a foreach whose body or {else} reads it.
	 *
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private function hoistIteratorTemps(array $stmts): array
	{
		$stmts = array_values($stmts);
		$result = [];
		foreach ($stmts as $i => $stmt) {
			$result[] = $stmt;
			$loop = $stmts[$i + 1] ?? null;
			if (
				!$this->isMarkedIteratorNew($stmt)
				|| !$stmt instanceof Expression
				|| !$stmt->expr instanceof Assign
				|| !$this->isVariableNamed($stmt->expr->var, self::ITERATOR_VAR)
				|| !$loop instanceof Foreach_
				|| !$this->readsIteratorTemp(
					array_merge($loop->stmts, ($stmts[$i + 2] ?? null) instanceof If_ ? [$stmts[$i + 2]] : []),
				)
			) {
				continue;
			}

			$result[] = $this->hoist(
				self::LOOP_ITERATOR_VAR,
				array_intersect_key($stmt->getAttributes(), self::LINE_ATTRIBUTES),
			);
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	private function hoist(string $variable, array $attributes): Expression
	{
		$assign = new Assign(
			new Variable($variable, $attributes),
			new New_(
				new FullyQualified($this->patterns()->name(self::ROLE_CACHING_ITERATOR), $attributes),
				[new Arg(new Array_([], $attributes), false, false, $attributes)],
				$attributes,
			),
			$attributes,
		);
		$assign->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_STATEMENT);
		$hoisted = new Expression($assign, $attributes);
		$hoisted->setAttribute(self::MARKER_ITERATOR_NEW, true);

		return $hoisted;
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function readsIteratorTemp(array $stmts): bool
	{
		$assigned = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, Assign::class) as $assign) {
			$assigned[spl_object_id($assign->var)] = true;
		}

		foreach ((new NodeFinder())->findInstanceOf($stmts, Variable::class) as $variable) {
			if ($variable->name === self::LOOP_ITERATOR_VAR && !isset($assigned[spl_object_id($variable)])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function markTrailingIncrement(array $stmts): bool
	{
		$last = $stmts[count($stmts) - 1] ?? null;
		if (
			!$last instanceof Expression
			|| !$this->isPostIncVariable($last->expr, $this->patterns()->name(self::ROLE_ITERATIONS_VAR))
		) {
			return false;
		}

		$last->expr->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_COUNTER);

		return true;
	}

	private function isIteratorEmptyCheck(Expr $expr): bool
	{
		return $expr instanceof MethodCall
			&& $this->isVariableNamed($expr->var, self::ITERATOR_VAR)
			&& $expr->name instanceof Node\Identifier
			&& $expr->name->toString() === 'isEmpty';
	}

	private function isIterationsReset(Stmt $stmt): bool
	{
		return $stmt instanceof Expression
			&& $stmt->expr instanceof Assign
			&& $this->isVariableNamed($stmt->expr->var, $this->patterns()->name(self::ROLE_ITERATIONS_VAR))
			&& $stmt->expr->expr instanceof Int_
			&& $stmt->expr->expr->value === 0;
	}

	private function isMarkedIteratorNew(Stmt $stmt): bool
	{
		return $stmt->getAttribute(self::MARKER_ITERATOR_NEW) === true;
	}

	private function isVariableNamed(Node $node, string $name): bool
	{
		return $node instanceof Variable && $node->name === $name;
	}

}
