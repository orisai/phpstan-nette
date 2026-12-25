<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\Application\UI\Multiplier;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\CheckedOffsets;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\MultiplierRows;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\MultipleNodeTypesRule;

/**
 * An existence check of a child of a multiplier is constant: the check creates the child.
 *
 * @implements MultipleNodeTypesRule<Expr>
 */
final class MultiplierRowCheckRule implements MultipleNodeTypesRule
{

	private MultiplierRows $rows;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, MultiplierRows $rows, bool $enabled)
	{
		$guard->validate();
		$this->rows = $rows;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [Isset_::class, Empty_::class, Coalesce::class, MethodCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$errors = [];
		foreach (CheckedOffsets::of($node) as [$receiver, $offset, $spelling, $line]) {
			$name = $this->rows->checkedName($receiver, $offset, $scope);
			$error = $name === null
				? null
				: ExistenceVerdict::check(
					$name,
					Multiplier::class,
					$spelling,
					Certainty::HAPPENS,
					[],
					$scope->getFile(),
					$line,
					MultiplierRows::TIP,
				);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	/**
	 * Whether the rule answers the check, so that PHPStan's finding is not needed.
	 */
	public function decides(ArrayDimFetch $check, Scope $scope): bool
	{
		return $this->enabled
			&& $check->dim !== null
			&& $this->rows->checkedName($check->var, $check->dim, $scope) !== null;
	}

}
