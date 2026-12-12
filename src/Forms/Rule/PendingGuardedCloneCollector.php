<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type Alternative array{string|null, list<string>}
 * @phpstan-type PendingGuardedClone array{int, string, list<list<Alternative>>, array<string, array{list<string>, list<string>, list<string>}>, list<string>, bool}
 *
 * @implements Collector<Node, PendingGuardedClone>
 */
// The clones of `$this` whose proof waits on the children a method running before may have added under a name, emitted
// by FormCloneRule and judged at the end of the run by the adds of every file (GuardedClonePendingJudgement): the line,
// the cloned type as the message names it, the paths reaching the clone, each a list of alternatives proving it (a name
// whose every object must be a form, null for none, with the forms the path holds there), each name with the classes
// whose adds may give the object a child of it, the forms their factories create and the subclass reasons of the adds
// index the analysis judged (ClonedChildren::deferredAt()), the closed project's assumptions, and whether the clone is
// possibly a throw otherwise.
// Not registered: the data is emitted by the rule.
final class PendingGuardedCloneCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return PendingGuardedClone|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null;
	}

}
