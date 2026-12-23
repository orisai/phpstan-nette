<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * The renderers a `{form x}` is reported on as they may not hold the component: template, line, name and renderers.
 * Not registered: the rule reporting them emits the data.
 *
 * @implements Collector<Node, array{string, int, string, list<string>}>
 */
final class MissingFormCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return array{string, int, string, list<string>}|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
