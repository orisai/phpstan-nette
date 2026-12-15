<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A clone of a value of a final class whose construction attaches a form, emitted by FormCloneRule (not registered) and
 * judged at the end of the run by the removals of every analysed file.
 *
 * @phpstan-type PendingClone array{int, string, list<string>, list<string>, list<Described>, list<Described>, list<string>}
 * @phpstan-import-type Described from ClonedChildren
 *
 * @implements Collector<Node, PendingClone>
 */
final class PendingTypedCloneCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return PendingClone|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
