<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\Rule;
use function is_string;

/**
 * Every method's form parameter of an analysis with its type, as FormReadTypeRule reports the reads.
 *
 * @implements Rule<InClassMethodNode>
 */
final class FormParamTypeRule implements Rule
{

	public function getNodeType(): string
	{
		return InClassMethodNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$errors = [];
		foreach ($node->getOriginalNode()->params as $param) {
			if (!$param->var instanceof Variable || !is_string($param->var->name)) {
				continue;
			}

			$type = $scope->getType($param->var);
			if (FormReadTypeRule::isForm($type)) {
				$errors[] = FormReadTypeRule::error('param:' . $param->var->name, $param, $type);
			}
		}

		return $errors;
	}

}
