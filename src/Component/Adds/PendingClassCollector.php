<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * What a worker reflects of a class a pending read asks about, so the end of the run judges the read without reflecting
 * the class. Not registered: the data is emitted with the pending read.
 *
 * @phpstan-import-type PendingProfile from ComponentAdds
 *
 * @implements Collector<Node, array{string, PendingProfile}>
 */
final class PendingClassCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return array{string, PendingProfile}|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
