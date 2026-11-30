<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @phpstan-type Pending array{int, string, string, list<string>, list<array{string, string, string}>}
 *
 * @implements Collector<Node, Pending>
 */
// A template's form macro naming a control whose absence depends on what first-party code may add to the forms it
// names (AbsenceJoin), emitted by PendingFormMacroRule and judged at the end of the run (FormMacroPendingJudgement):
// the line, the form, the dotted path, the renderers and the questions to the adds. Not registered: the data is
// emitted by the rule.
final class PendingFormMacroCollector implements Collector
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
