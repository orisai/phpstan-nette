<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use PhpParser\Node;
use PHPStan\Collectors\Collector;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;

/**
 * An area's reads judged at the end of the run once the adds of every file are known: the collector its rule emits them
 * to, and the findings of the entries of a file.
 */
interface PendingJudgement
{

	/**
	 * @return class-string<Collector<Node, mixed>>
	 */
	public function collectorType(): string;

	/**
	 * @param list<mixed> $entries
	 * @param CollectedDataNode $collected what every collector and rule collected in the run
	 * @return list<IdentifierRuleError>
	 */
	public function judge(string $file, array $entries, ChildAdds $adds, CollectedDataNode $collected): array;

}
