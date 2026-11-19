<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function preg_match_all;
use function strpos;
use const PREG_SET_ORDER;

/**
 * @implements Rule<Node>
 */
final class TemplateDocTypesRule implements Rule
{

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$class = $scope->getClassReflection();
		if ($class === null || strpos($class->getName(), 'LatteTpl') !== 0 || !$node instanceof Node\Stmt) {
			return [];
		}

		$doc = $node->getDocComment();
		if ($doc === null) {
			return [];
		}

		$errors = [];
		preg_match_all('~@(?:phpstan-)?(?:param|var)\s+(.+?)\s+\$(\w+)~', $doc->getText(), $matches, PREG_SET_ORDER);
		foreach ($matches as [, $type, $name]) {
			$errors[] = RuleErrorBuilder::message('$' . $name . ': ' . $type)
				->identifier('test.templateDocType')
				->build();
		}

		return $errors;
	}

}
