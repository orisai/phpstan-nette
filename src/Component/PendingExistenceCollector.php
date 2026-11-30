<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type Pending array{string, string, string, int, list<Partial>, string|null}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, Pending>
 */
// The reads and existence checks of a child whose answer depends on what first-party code may add, emitted by
// ComponentExistenceRule and judged at the end of the run (ComponentAddsJudgementRule): what is read or checked
// ('read', 'isset()', 'offsetExists()'), the name, the class or classes named in the message, the line, and the tree's
// answer of each class the receiver may be, and for a read what PHPStan reports next on its IComponent type
// (ReadFollowUpNodeVisitor). Not registered: the data is emitted by the rule.
final class PendingExistenceCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return Pending|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null;
	}

}
