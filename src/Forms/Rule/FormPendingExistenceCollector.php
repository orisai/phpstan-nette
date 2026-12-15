<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A read of a form child its shape lacks, emitted by FormShapeUnknownAccessRule (not registered) and judged at the end
 * of the run: the kind of read, the name, the line, the instance's partial answer and PHPStan's follow-up report.
 *
 * @phpstan-type FormPending array{string, string, int, non-empty-list<Partial>, string|null}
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
