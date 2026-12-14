<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\Rule;
use function array_values;

/**
 * A rule judging some of its findings at the end of the run, tested with that judgement: the rule's own nodes, and the
 * collected data for the judgement rule.
 *
 * @implements Rule<Node>
 */
final class JudgedRule implements Rule
{

	/** @var Rule<*> */
	private Rule $rule;

	/** @var list<Rule<CollectedDataNode>> */
	private array $judgements;

	/**
	 * @param Rule<*> $rule
	 * @param Rule<CollectedDataNode> ...$judgements
	 */
	public function __construct(Rule $rule, Rule ...$judgements)
	{
		$this->rule = $rule;
		$this->judgements = array_values($judgements);
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if ($node instanceof CollectedDataNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			$errors = [];
			foreach ($this->judgements as $judgement) {
				$errors = [...$errors, ...$judgement->processNode($node, $scope)];
			}

			return $errors;
		}

		$types = $this->rule instanceof MultipleNodeTypesRule
			? $this->rule->getNodeTypes()
			: [$this->rule->getNodeType()];
		foreach ($types as $type) {
			if ($node instanceof $type) {
				return $this->rule->processNode($node, $scope); // @phpstan-ignore argument.type
			}
		}

		return [];
	}

}
