<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A template's form macro naming a control whose absence depends on what first-party code may add to its forms,
 * judged at the end of the run. Not registered: PendingFormMacroRule emits the data.
 *
 * @phpstan-type Pending array{0: int, 1: string, 2: string, 3: list<string>, 4: list<array{string, string, string}>, 5: array{string, string, string, bool, bool}|null, 6: TagKey|null}
 * @phpstan-import-type TagKey from TagOrder
 *
 * @implements Collector<Node, Pending>
 *
 * @codeCoverageIgnore never registered; PendingFormMacroRule emits its data
 */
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
