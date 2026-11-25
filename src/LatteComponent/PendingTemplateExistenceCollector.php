<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type Pending array{string, string, string, int, array<string, Partial>, string|null, bool}
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements Collector<Node, Pending>
 */
// A template's reads of a child of its renderers whose answer depends on what first-party code may add, emitted by
// TemplateComponentExistenceRule and judged at the end of the run (TemplatePendingJudgement): the name, the type named in
// the message, the renderer variable, the line, the tree's answer of each renderer, and the provenance tip of the line.
// Not registered: the data is emitted by the rule.
final class PendingTemplateExistenceCollector implements Collector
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
