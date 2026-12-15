<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * A clone of `$this` whose proof waits on the children an earlier method may have added under a name, emitted by
 * FormCloneRule (not registered) and judged at the end of the run by the adds of every file.
 *
 * @phpstan-type Alternative array{string|null, list<string>}
 * @phpstan-type PendingGuardedClone array{int, string, list<list<Alternative>>, array<string, array{list<string>, list<string>, list<string>}>, list<string>, bool}
 *
 * @implements Collector<Node, PendingGuardedClone>
 */
final class PendingGuardedCloneCollector implements Collector
{

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

	/**
	 * @return PendingGuardedClone|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		return null; // @codeCoverageIgnore not registered, PHPStan never calls it
	}

}
