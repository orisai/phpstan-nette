<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function is_string;
use function sprintf;
use function ucfirst;

/**
 * Reports a template variable read PHP assigns on some paths only, or only after the render, with the reason; a read
 * inside isset(), empty() or `??` is not reported.
 *
 * @implements Rule<Variable>
 */
final class PathVariableRule implements Rule
{

	public const UNDEFINED = 'variable.undefined';

	public function getNodeType(): string
	{
		return Variable::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!is_string($node->name)
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
		) {
			return [];
		}

		$verdict = PathVariableIgnoreExtension::verdict($node, $scope);
		if ($verdict === null) {
			return [];
		}

		[$certain, $reason] = $verdict;
		$name = $node->name;
		$message = $certain
			? sprintf('Undefined variable: $%s', $name)
			: sprintf('Variable $%s might not be defined.', $name);
		$tip = ucfirst($reason) . '.';

		return [
			RuleErrorBuilder::message($message)
				->identifier(self::UNDEFINED)
				->tip($tip)
				->build(),
		];
	}

}
