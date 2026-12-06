<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use OriPhpstan\Trace\Hierarchy\ClassHierarchy;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * At the end of an analysis, in the main process, what building the class hierarchy index read there.
 *
 * @implements Rule<CollectedDataNode>
 */
final class HierarchyStatsRule implements Rule
{

	public const PREFIX = 'hierarchy';

	private ClassHierarchy $hierarchy;

	public function __construct(ClassHierarchy $hierarchy)
	{
		$this->hierarchy = $hierarchy;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$stats = $this->hierarchy->stats();

		return [
			RuleErrorBuilder::message(
				self::PREFIX . '|files ' . $stats['files'] . '|directories ' . $stats['directories']
					. '|hashed ' . $stats['hashed'] . '|tokenised ' . $stats['tokenised'],
			)
				->identifier('tests.hierarchy')
				->file(__FILE__)
				->line(1)
				->build(),
		];
	}

}
