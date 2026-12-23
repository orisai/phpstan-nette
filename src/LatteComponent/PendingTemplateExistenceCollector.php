<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A template's reads of a child of its renderers whose answer depends on what first-party code may add, judged at the
 * end of the run. Not registered: TemplateComponentExistenceRule emits the data.
 *
 * @phpstan-type Pending array{0: string, 1: string, 2: string, 3: int, 4: array<string, Partial>, 5: string|null, 6: bool, 7: array{string, bool}|null, 8: bool, 9: bool}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, Pending>
 */
final class PendingTemplateExistenceCollector implements Collector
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
