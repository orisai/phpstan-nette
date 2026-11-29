<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Adds\CollectedAddFacts;
use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\ComponentAddsValueExtension;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Tracing\Support\RerunValueExtension;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use function ksort;

/**
 * @implements Rule<CollectedDataNode>
 */
// The reads whose answer depends on what first-party code may add, judged once the run has every file's adds: those of
// the files the run analysed as their workers typed them (TypedAddsCollector), the others' from the syntactic index.
// Runs in the coordinator over the cached and the fresh data of every run, so a read is judged by the adds of a file
// the reading file never read, without analysing the reading file again.
final class ComponentAddsJudgementRule implements Rule
{

	private ComponentAdds $adds;

	private ComponentAddIndex $index;

	private ConfiguredCalls $configured;

	/** @var list<PendingJudgement> */
	private array $judgements;

	/**
	 * @param list<PendingJudgement> $judgements
	 */
	public function __construct(
		ComponentAdds $adds,
		ComponentAddIndex $index,
		array $judgements,
		ConfiguredCalls $configured
	)
	{
		$this->adds = $adds;
		$this->index = $index;
		$this->judgements = $judgements;
		$this->configured = $configured;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$pending = [];
		foreach ($this->judgements as $index => $judgement) {
			foreach ($node->get($judgement->collectorType()) as $file => $entries) {
				$pending[$index][$file] = $entries;
			}
		}

		if ($pending === []) {
			return [];
		}

		// The methods a DI configuration calls decide which methods run (Instances::happens()).
		$scope->trackValueDependency(ComponentAddsValueExtension::class, ComponentAddsValueExtension::CONFIGURED);
		$facts = new CollectedAddFacts($this->index, $node, true, $this->configured);
		// What the workers resolved is all in the collected data. A judgement that reflects a class, which PHPStan records
		// as a dependency of the rule, or reads a file from the index declares first a value no two runs share, so that
		// PHPStan neither reuses its errors nor evaluates the classes' dependencies to find out.
		$rerun = static function () use ($scope): void {
			$scope->trackValueDependency(RerunValueExtension::class, self::class);
		};
		$adds = $this->adds->withFacts($facts, $rerun);
		$errors = [];
		foreach ($pending as $index => $files) {
			ksort($files);
			foreach ($files as $file => $entries) {
				foreach ($this->judgements[$index]->judge($file, $entries, $adds) as $error) {
					$errors[] = $error;
				}
			}
		}

		if ($facts->readIndex()) {
			$rerun();
		}

		return $errors;
	}

}
