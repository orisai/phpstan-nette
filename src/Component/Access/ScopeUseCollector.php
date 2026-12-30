<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * The parts of `@orisai-nette-component-scope` lines a file uses, emitted by the rules judging what the lines allow and
 * read by UnusedScopeTagRule; not registered.
 *
 * @phpstan-import-type Uses from ScopeUses
 *
 * @implements Collector<Node, Uses>
 */
final class ScopeUseCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return Uses|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
