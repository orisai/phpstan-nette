<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Declarations\VarTypePlacement;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Expr\NativeTypeExpr;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use Throwable;
use function array_key_exists;
use function count;
use function is_string;
use function preg_match;
use function strncmp;

/**
 * Checks a mid-file {varType}'s declared type against the inferred type of the expression its anchor assigns, in the
 * scope of the assignment.
 *
 * @implements MultipleNodeTypesRule<Node\Stmt>
 */
final class LatteVarTypeExpressionRule implements MultipleNodeTypesRule
{

	/** DeclarationInjector's carrier of a declared type: an assignment reading one is the injection itself. */
	private const INJECTED_CARRIER_PATTERN = '~^prop_\d+_~';

	private TemplateEdgeIndex $edgeIndex;

	private TypeStringResolver $typeStringResolver;

	private VarTypeExpressionChecker $checker;

	/** @var array<string, list<VarTypePlacement>> */
	private array $placementsByFile = [];

	/**
	 * Round-robin cursor of several {varType} tags for one variable on one anchor line, per traversal and line, kind
	 * and name.
	 *
	 * @var array<string, int>
	 */
	private array $matchCursor = [];

	public function __construct(
		ConfigurationGuard $guard,
		TemplateEdgeIndex $edgeIndex,
		TypeStringResolver $typeStringResolver,
		VarTypeExpressionChecker $checker
	)
	{
		$guard->validate();
		$this->edgeIndex = $edgeIndex;
		$this->typeStringResolver = $typeStringResolver;
		$this->checker = $checker;
	}

	public function getNodeType(): string
	{
		return Node\Stmt::class; // @codeCoverageIgnore PHPStan dispatches by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [Expression::class, Foreach_::class];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$node instanceof Expression && !$node instanceof Foreach_) {
			return []; // @codeCoverageIgnore PHPStan passes only the getNodeTypes() nodes
		}

		if (!TemplatePath::is($scope->getFile())) {
			return [];
		}

		$placements = $this->placementsFor($scope->getFile());
		if ($placements === []) {
			return [];
		}

		return $node instanceof Foreach_
			? $this->processForeach($node, $scope, $placements)
			: $this->processExpression($node, $scope, $placements);
	}

	/**
	 * @param list<VarTypePlacement> $placements
	 * @return list<IdentifierRuleError>
	 */
	private function processExpression(Expression $node, Scope $scope, array $placements): array
	{
		$expr = $node->expr;
		if (!$expr instanceof Assign && !$expr instanceof AssignRef && !$expr instanceof AssignOp) {
			return [];
		}

		if (!$expr->var instanceof Variable || !is_string($expr->var->name)) {
			return [];
		}

		if ($this->isInjectedCarrier($expr->expr)) {
			return [];
		}

		$placement = $this->matchPlacement(
			$placements,
			$scope,
			$node->getStartLine(),
			VarTypePlacement::ANCHOR_ASSIGN,
			$expr->var->name,
		);
		if ($placement === null) {
			return [];
		}

		return $this->compare($scope, $placement, $expr->expr);
	}

	/**
	 * @param list<VarTypePlacement> $placements
	 * @return list<IdentifierRuleError>
	 */
	private function processForeach(Foreach_ $node, Scope $scope, array $placements): array
	{
		$line = $node->getStartLine();
		$errors = [];

		if ($node->expr instanceof Variable && is_string($node->expr->name)) {
			$placement = $this->matchPlacement(
				$placements,
				$scope,
				$line,
				VarTypePlacement::ANCHOR_FOREACH,
				$node->expr->name,
			);
			if ($placement !== null) {
				foreach ($this->compare($scope, $placement, $node->expr) as $error) {
					$errors[] = $error;
				}
			}
		}

		if ($node->keyVar instanceof Variable && is_string($node->keyVar->name)) {
			$placement = $this->matchPlacement(
				$placements,
				$scope,
				$line,
				VarTypePlacement::ANCHOR_FOREACH,
				$node->keyVar->name,
			);
			if ($placement !== null) {
				foreach ($this->compare($scope, $placement, new NativeTypeExpr(
					$scope->getIterableKeyType($scope->getScopeType($node->expr)),
					$scope->getIterableKeyType($scope->getScopeNativeType($node->expr)),
				)) as $error) {
					$errors[] = $error;
				}
			}
		}

		if ($node->valueVar instanceof Variable && is_string($node->valueVar->name)) {
			$placement = $this->matchPlacement(
				$placements,
				$scope,
				$line,
				VarTypePlacement::ANCHOR_FOREACH,
				$node->valueVar->name,
			);
			if ($placement !== null) {
				foreach ($this->compare($scope, $placement, new NativeTypeExpr(
					$scope->getIterableValueType($scope->getScopeType($node->expr)),
					$scope->getIterableValueType($scope->getScopeNativeType($node->expr)),
				)) as $error) {
					$errors[] = $error;
				}
			}
		}

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function compare(Scope $scope, VarTypePlacement $placement, Expr $expr): array
	{
		try {
			$declared = $this->typeStringResolver->resolve($placement->getType());
		} catch (Throwable $e) {
			// unknownType or the compiler's parse error already reports a malformed type.
			return [];
		}

		return $this->checker->check($scope, $placement->getName(), $expr, $declared, $placement->getLine());
	}

	/** The compiled method being traversed: each context clone re-visits the same statements, so the cursor restarts. */
	private function traversalKey(Scope $scope): string
	{
		$function = $scope->getFunction();

		return $scope->getFile() . "\0" . ($function !== null ? $function->getName() : '');
	}

	/** Whether the traversed method is a named block's: the compiled class has no other method named `block*`. */
	private function isBlockTraversal(Scope $scope): bool
	{
		$function = $scope->getFunction();

		return $function !== null && strncmp($function->getName(), 'block', 5) === 0;
	}

	/**
	 * @param list<VarTypePlacement> $placements
	 * @param VarTypePlacement::ANCHOR_* $kind
	 */
	private function matchPlacement(
		array $placements,
		Scope $scope,
		int $line,
		string $kind,
		string $name
	): ?VarTypePlacement
	{
		$isBlockTraversal = $this->isBlockTraversal($scope);

		$candidates = [];
		foreach ($placements as $placement) {
			if (
				$placement->getAnchorKind() === $kind
				&& $placement->getAnchorLine() === $line
				&& $placement->getName() === $name
				&& $placement->isInsideBlockBody() === $isBlockTraversal
			) {
				$candidates[] = $placement;
			}
		}

		if ($candidates === []) {
			return null;
		}

		$key = $this->traversalKey($scope) . ':' . $line . ':' . $kind . ':' . $name;
		$index = ($this->matchCursor[$key] ?? 0) % count($candidates);
		$this->matchCursor[$key] = $index + 1;

		return $candidates[$index];
	}

	private function isInjectedCarrier(Expr $expr): bool
	{
		return $expr instanceof StaticPropertyFetch
			&& $expr->name instanceof Node\Identifier
			&& preg_match(self::INJECTED_CARRIER_PATTERN, $expr->name->toString()) === 1;
	}

	/**
	 * @return list<VarTypePlacement>
	 */
	private function placementsFor(string $file): array
	{
		if (array_key_exists($file, $this->placementsByFile)) {
			return $this->placementsByFile[$file];
		}

		return $this->placementsByFile[$file] = $this->edgeIndex->declarationsFor($file)->getVarTypePlacements();
	}

}
