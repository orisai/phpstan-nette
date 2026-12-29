<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * The reads, existence checks and tags of a child whose answer depends on what first-party code may add, emitted by
 * ComponentExistenceRule and ScopeTagPathRule and judged at the end of the run (ComponentAddsJudgementRule); not registered.
 *
 * @phpstan-type Pending array{0: string, 1: string, 2: string, 3: int, 4: list<Partial>, 5: string|null, 6?: array{string, bool}}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, Pending>
 */
final class PendingExistenceCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return Pending|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
