<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;

/**
 * @phpstan-import-type Declaration from DeclaredHierarchy
 *
 * @implements Collector<FileNode, array{string, list<Declaration>, list<list<list<string>>>}>
 */
final class TypedAddsCollector implements Collector
{

	private TypedAddSites $sites;

	private bool $enabled;

	public function __construct(TypedAddSites $sites, bool $enabled)
	{
		$this->sites = $sites;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @return array{string, list<Declaration>, list<list<list<string>>>}|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled) {
			return null;
		}

		[$adds, $declarations, $sites] = (new ComponentAddExtractor())->extract($node->getNodes(), true);
		$this->sites->expect($scope->getFile(), $sites);

		return [$adds === [] ? '' : ComponentAddIndex::encode($adds), $declarations, $sites];
	}

}
