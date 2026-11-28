<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Debug;

use OriPhpstan\Nette\Tracing\Debug\TraceDumpRule;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use function method_exists;

// Every rule the extension registers except dumpTrace()'s, run as one.

/**
 * @implements Rule<Node>
 */
final class EveryRuleButTheDump implements Rule
{

	/** @var list<Rule<Node>> */
	private array $rules = [];

	/**
	 * @param array<mixed> $rules
	 */
	public function __construct(array $rules)
	{
		foreach ($rules as $rule) {
			if ($rule instanceof Rule && !$rule instanceof TraceDumpRule) {
				$this->rules[] = $rule;
			}
		}
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$errors = [];
		foreach ($this->rules as $rule) {
			$types = method_exists($rule, 'getNodeTypes') ? $rule->getNodeTypes() : [$rule->getNodeType()];
			$matches = false;
			foreach ($types as $type) {
				$matches = $matches || $node instanceof $type;
			}

			if (!$matches) {
				continue;
			}

			foreach ($rule->processNode($node, $scope) as $error) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

}
