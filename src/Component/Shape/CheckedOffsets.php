<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CoalesceExpressionNode;
use PHPStan\Node\EmptyExpressionNode;
use PHPStan\Node\IssetExpressionNode;
use PHPStan\Type\VerbosityLevel;
use function sprintf;
use function strpos;

/** The offsets whose existence a construct checks: `isset()`, `empty()`, `??` and `offsetExists()`. */
final class CheckedOffsets
{

	private function __construct()
	{
	}

	/**
	 * @return list<array{Expr, Expr, string, int}> the receiver, the offset, the construct as a finding words it and the
	 *   line of the finding
	 */
	public static function of(Node $node): array
	{
		if ($node instanceof Isset_) {
			$checked = [];
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && $var->dim !== null) {
					$checked[] = [$var->var, $var->dim, 'in isset()', $var->getStartLine()];
				}
			}

			return $checked;
		}

		if ($node instanceof Empty_ || $node instanceof Coalesce) {
			$checked = $node instanceof Empty_ ? $node->expr : $node->left;

			return $checked instanceof ArrayDimFetch && $checked->dim !== null
				? [[
					$checked->var,
					$checked->dim,
					$node instanceof Empty_ ? 'in empty()' : 'on left side of ??',
					$node->getStartLine(),
				]]
				: [];
		}

		if (
			!$node instanceof MethodCall
			|| $node->isPartialFunctionApplication()
			|| !$node->name instanceof Identifier
			|| $node->name->toLowerString() !== 'offsetexists'
			|| !isset($node->getArgs()[0])
			|| $node->getArgs()[0]->unpack
		) {
			return [];
		}

		return [[$node->var, $node->getArgs()[0]->value, 'in offsetExists()', $node->getStartLine()]];
	}

	/**
	 * The offsets PHPStan's own finding of a constant existence check may be of.
	 *
	 * @return list<ArrayDimFetch>
	 */
	public static function reportedByPhpstan(Error $error, Node $node, Scope $scope): array
	{
		if ($error->getIdentifier() === 'nullCoalesce.offset' && $node instanceof CoalesceExpressionNode) {
			$check = $node->getOriginalExpr();

			return $check instanceof Coalesce && $check->left instanceof ArrayDimFetch ? [$check->left] : [];
		}

		if ($error->getIdentifier() === 'empty.offset' && $node instanceof EmptyExpressionNode) {
			$check = $node->getExprResult()->getExpr();

			return $check instanceof ArrayDimFetch ? [$check] : [];
		}

		if ($error->getIdentifier() !== 'isset.offset' || !$node instanceof IssetExpressionNode) {
			return [];
		}

		$reported = [];
		foreach ($node->getVarResults() as $result) {
			$check = $result->getExpr();
			if (!$check instanceof ArrayDimFetch || $check->dim === null) {
				continue;
			}

			while ($check instanceof ArrayDimFetch && $check->dim !== null) {
				if (self::isNamedBy($error, $check->var, $check->dim, $scope)) {
					$reported[] = $check;

					break;
				}

				$check = $check->var;
			}
		}

		return $reported;
	}

	private static function isNamedBy(Error $error, Expr $receiver, Expr $offset, Scope $scope): bool
	{
		// PHPStan answers a node of a check with null already removed, a copy of it with its own type, and names the
		// native type with treatPhpDocTypesAsCertain off.
		$types = [
			$scope->getType($receiver),
			$scope->getType(clone $receiver),
			$scope->getNativeType(clone $receiver),
		];
		foreach ($types as $type) {
			if (strpos($error->getMessage(), sprintf(
				'Offset %s on %s in isset()',
				$scope->getType($offset)->describe(VerbosityLevel::value()),
				$type->describe(VerbosityLevel::value()),
			)) === 0) {
				return true;
			}
		}

		return false;
	}

}
