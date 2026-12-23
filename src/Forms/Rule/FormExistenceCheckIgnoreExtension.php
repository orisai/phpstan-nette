<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\Container;
use PHPStan\Node\CoalesceExpressionNode;
use PHPStan\Node\EmptyExpressionNode;
use PHPStan\Node\IssetExpressionNode;
use PHPStan\Type\VerbosityLevel;
use function sprintf;
use function strpos;

/**
 * Ignores PHPStan's own finding of a constant `isset($form['x'])`, `empty($form['x'])` or `$form['x'] ?? …` where
 * FormExistenceCheckConstantRule decides the check.
 */
final class FormExistenceCheckIgnoreExtension implements IgnoreErrorExtension
{

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		if (!$scope instanceof DependencyTracker) {
			return false; // @codeCoverageIgnore PHPStan's scope tracks dependencies
		}

		if ($error->getIdentifier() === 'nullCoalesce.offset' && $node instanceof CoalesceExpressionNode) {
			$check = $node->getOriginalExpr();

			return $check instanceof Coalesce
				&& $check->left instanceof ArrayDimFetch
				&& $this->rule()->decides($check->left, $scope);
		}

		if ($error->getIdentifier() === 'empty.offset' && $node instanceof EmptyExpressionNode) {
			$check = $node->getExprResult()->getExpr();

			return $check instanceof ArrayDimFetch && $this->rule()->decides($check, $scope);
		}

		if ($error->getIdentifier() !== 'isset.offset' || !$node instanceof IssetExpressionNode) {
			return false;
		}

		foreach ($node->getVarResults() as $result) {
			$check = $result->getExpr();
			if (
				$check instanceof ArrayDimFetch
				&& $check->dim !== null
				&& strpos($error->getMessage(), sprintf(
					'Offset %s on %s in isset()',
					$scope->getType($check->dim)->describe(VerbosityLevel::value()),
					$scope->getType($check->var)->describe(VerbosityLevel::value()),
				)) === 0
				&& $this->rule()->decides($check, $scope)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The rule, created only for an error it may decide.
	 */
	private function rule(): FormExistenceCheckConstantRule
	{
		return $this->container->getByType(FormExistenceCheckConstantRule::class);
	}

}
