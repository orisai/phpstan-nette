<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type FormPending array{string, string, int, non-empty-list<Partial>, string|null}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, FormPending>
 */
// The reads of a form child whose shape lacks the name, on a form instance the analysis knows by the path it is read at,
// emitted by FormShapeUnknownAccessRule and judged at the end of the run by what first-party code may add to that
// instance (FormExistencePendingJudgement): the kind of read, the name, the line, the partial answer of the instance and
// what PHPStan reports next on the read's IComponent type (ReadFollowUpNodeVisitor).
// Not registered: the data is emitted by the rule.
final class FormPendingExistenceCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return FormPending|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null;
	}

}
