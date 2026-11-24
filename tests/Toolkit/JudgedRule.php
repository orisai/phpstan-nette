<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\Rule;

/**
 * @implements Rule<Node>
 */
// A rule judging some of its findings at the end of the run, tested with that judgement: the rule's own nodes, and the
// collected data for the judgement rule.
final class JudgedRule implements Rule
{

	/** @var Rule<*> */
	private Rule $rule;

	private ComponentAddsJudgementRule $judgement;

	/**
	 * @param Rule<*> $rule
	 */
	public function __construct(Rule $rule, ComponentAddsJudgementRule $judgement)
	{
		$this->rule = $rule;
		$this->judgement = $judgement;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if ($node instanceof CollectedDataNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return $this->judgement->processNode($node, $scope);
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
