<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * The adds to components handed over in a way the analysis does not follow, emitted by OutsideActionRule where they are
 * handed over and read by UnfollowedAddRule; not registered.
 *
 * @phpstan-type UnfollowedAdd array{string, int, string, string, string}
 *
 * @implements Collector<Node, UnfollowedAdd>
 */
final class UnfollowedAddCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return UnfollowedAdd|null the file and the line of the add, the code it stands in, the code handing the component
	 *   over and how it reaches it
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
