<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * The `@orisai-nette-component-scope` lines in effect of a class with its line in the file, emitted by ScopeLineRule and
 * read by UnusedScopeTagRule; not registered.
 *
 * @phpstan-type Declared array{string, int, list<string>}
 *
 * @implements Collector<Node, Declared>
 */
final class ScopeLineCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return Declared|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
