<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function ksort;

/**
 * At the end of an analysis, in the main process, how many values each store computed there.
 *
 * @implements Rule<CollectedDataNode>
 */
final class ComputationCountRule implements Rule
{

	public const PREFIX = 'computations';

	private OpenQuestions $questions;

	public function __construct(OpenQuestions $questions)
	{
		$this->questions = $questions;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$computations = $this->questions->computations();
		ksort($computations);
		$errors = [];
		foreach ($computations as $kind => $count) {
			$errors[] = RuleErrorBuilder::message(self::PREFIX . '|' . $kind . '|' . $count)
				->identifier('tests.computations')
				->file(__FILE__)
				->line(1)
				->build();
		}

		return $errors;
	}

}
