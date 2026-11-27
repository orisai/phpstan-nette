<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function ksort;

/**
 * At the end of a one-process analysis, what the traced shapes were asked, how many answers they computed, and how many
 * reads of a local asked the trace and how many bodies it traced for them.
 *
 * @implements Rule<CollectedDataNode>
 */
final class TracedAskCountRule implements Rule
{

	public const PREFIX = 'tracedAsk';

	public const COMPUTED = 'tracedComputed';

	public const LOCAL = 'tracedLocal';

	private CountingFormShapes $counting;

	private TracedFormShapes $traced;

	public function __construct(CountingFormShapes $counting, TracedFormShapes $traced)
	{
		$this->counting = $counting;
		$this->traced = $traced;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$asked = $this->counting->getAsked();
		ksort($asked);
		$errors = [];
		foreach ($asked as $key => $count) {
			$errors[] = RuleErrorBuilder::message(self::PREFIX . '|' . $key . '|' . $count)
				->identifier('tests.tracedAsk')
				->file(__FILE__)
				->line(1)
				->build();
		}

		$errors[] = RuleErrorBuilder::message(self::COMPUTED . '|' . $this->traced->computedAnswers())
			->identifier('tests.tracedComputed')
			->file(__FILE__)
			->line(1)
			->build();

		$errors[] = RuleErrorBuilder::message(
			self::LOCAL . '|' . $this->counting->getLocalReads() . '|' . $this->traced->tracedBodies(),
		)
			->identifier('tests.tracedLocal')
			->file(__FILE__)
			->line(1)
			->build();

		return $errors;
	}

}
