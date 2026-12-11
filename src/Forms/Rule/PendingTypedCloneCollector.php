<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type PendingClone array{int, string, list<string>, list<string>, list<Described>, list<Described>, list<string>}
 * @phpstan-import-type Described from ClonedChildren
 *
 * @implements Collector<Node, PendingClone>
 */
// The clones of a value of a final class whose construction attaches a form, emitted by FormCloneRule and judged at the
// end of the run by the removals of every analysed file (TypedCloneJudgementRule): the line, the cloned type as the
// message names it, the forms' and the cloned classes, the described classes holding the form (the cloned classes, the
// children between) and held on the way (the forms, the children between), and the closed project's assumptions the
// construction rests on.
// Not registered: the data is emitted by the rule.
final class PendingTypedCloneCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return PendingClone|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null;
	}

}
