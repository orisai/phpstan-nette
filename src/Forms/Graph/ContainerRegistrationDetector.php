<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use function count;
use function is_string;
use function spl_object_id;

/**
 * What a container method's own body registers on `$this`, read syntactically: `$this[$name] = …`,
 * `$this->addComponent(…, $name)` and an add* call; it reads no types and follows no callee.
 */
final class ContainerRegistrationDetector
{

	private const BRANCHING_NODES = [
		If_::class,
		Switch_::class,
		Foreach_::class,
		For_::class,
		While_::class,
		Do_::class,
		TryCatch::class,
		Ternary::class,
		Match_::class,
	];

	/**
	 * @param array<Node>|null $stmts the method's statements, null for a body there is none of (an
	 *     abstract or interface declaration) — as against an empty body, which registers nothing
	 * @param array<string, int> $parameterIndexes the declaration's own parameter names
	 * @return list<DetectedRegistration>
	 */
	public function registrations(?array $stmts, array $parameterIndexes): array
	{
		if ($stmts === null || $stmts === []) {
			return [];
		}

		$closureInnerIds = ClosureScope::innerNodeIds($stmts);
		$branchInnerIds = $this->branchInnerNodeIds($stmts);

		$registrations = [];
		foreach ((new NodeFinder())->find($stmts, static fn (Node $n): bool => $n instanceof Assign
			|| $n instanceof MethodCall
			|| $n instanceof NullsafeMethodCall) as $node) {
			if (isset($closureInnerIds[spl_object_id($node)])) {
				continue;
			}

			$site = $this->nameExpressionOf($node);
			if ($site === null) {
				continue;
			}

			$parameter = $this->nameParameter($site[0], $parameterIndexes);
			$registrations[] = new DetectedRegistration(
				$parameter,
				$parameter === null ? null : $parameterIndexes[$parameter],
				isset($branchInnerIds[spl_object_id($node)]),
			);
		}

		return $registrations;
	}

	/**
	 * The expression naming the registered component.
	 *
	 * @return array{Expr|null}|null the expression in a one-element list, `[null]` for a name this cannot read; null for no registration
	 */
	private function nameExpressionOf(Node $node): ?array
	{
		if ($node instanceof Assign) {
			return $node->var instanceof ArrayDimFetch && $this->isThis($node->var->var)
				? [$node->var->dim]
				: null;
		}

		if (!$node instanceof MethodCall && !$node instanceof NullsafeMethodCall) {
			return null;
		}

		// A first-class callable references the adder without running it, so this body registers nothing.
		if (!$this->isThis($node->var) || !$node->name instanceof Identifier || $node->isPartialFunctionApplication()) {
			return null;
		}

		$method = $node->name->toString();
		$args = $node->getArgs();

		// addComponent(IComponent $component, ?string $name) is the one registering signature whose
		// name is not argument 0, and it is also an add* name, so it has to be answered first.
		if ($method === 'addComponent') {
			return [isset($args[1]) && !$args[1]->unpack ? $args[1]->value : null];
		}

		if (!RegisteringMethodName::matches($method)) {
			return null;
		}

		return [isset($args[0]) && !$args[0]->unpack ? $args[0]->value : null];
	}

	/**
	 * @param array<string, int> $parameterIndexes
	 */
	private function nameParameter(?Expr $nameExpr, array $parameterIndexes): ?string
	{
		if (!$nameExpr instanceof Variable || !is_string($nameExpr->name)) {
			return null;
		}

		return isset($parameterIndexes[$nameExpr->name]) ? $nameExpr->name : null;
	}

	private function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	/**
	 * The ids of every node inside a branch, a loop or a try: the registrations that are not simply reached.
	 *
	 * @param array<Node> $stmts
	 * @return array<int, true>
	 */
	private function branchInnerNodeIds(array $stmts): array
	{
		$finder = new NodeFinder();

		$ids = [];
		foreach ($finder->find($stmts, static function (Node $n): bool {
			foreach (self::BRANCHING_NODES as $class) {
				if ($n instanceof $class) {
					return true;
				}
			}

			return false;
		}) as $branching) {
			foreach ($finder->findInstanceOf([$branching], Node::class) as $inner) {
				if ($inner !== $branching) {
					$ids[spl_object_id($inner)] = true;
				}
			}
		}

		return $ids;
	}

	/**
	 * @return array<string, int>
	 */
	public static function parameterIndexes(FunctionLike $function): array
	{
		$indexes = [];
		foreach ($function->getParams() as $index => $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$indexes[$param->var->name] = (int) $index;
			}
		}

		return $indexes;
	}

	/**
	 * The one registration a single orisai-nette-form-adds tag could summarise: exactly one, not conditional, named by one of the
	 * method's own parameters.
	 *
	 * @param list<DetectedRegistration> $registrations
	 * @return DetectedRegistration|null null for several components, a literal name or a registration some path may skip
	 */
	public static function annotatableRegistration(array $registrations): ?DetectedRegistration
	{
		if (count($registrations) !== 1) {
			return null;
		}

		$only = $registrations[0];

		return !$only->isConditional() && $only->getNameParameter() !== null ? $only : null;
	}

	/**
	 * Whether the walk's convention, one component named by the call's first argument, describes this body.
	 *
	 * @param list<DetectedRegistration> $registrations
	 * @return bool false when the body registers under a name the convention would misread, or more than it accounts for
	 */
	public static function matchesFirstArgumentConvention(array $registrations): bool
	{
		return count($registrations) === 1
			&& !$registrations[0]->isConditional()
			&& $registrations[0]->getNameParameterIndex() === 0;
	}

}
