<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A read of a form child its shape lacks (not registered): the kind of read, name, line, partial answer, PHPStan's
 * follow-up report, and of a read through an override the receiver's class, the override and whether it gave that.
 *
 * @phpstan-type FormPending array{0: string, 1: string, 2: int, 3: non-empty-list<Partial>, 4: string|null, 5?: array{string, string, bool}}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, FormPending>
 */
final class FormPendingExistenceCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return FormPending|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
