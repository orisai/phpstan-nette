<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @implements Collector<Expr, array{string, list<string>|string|null, bool}>
 */
final class TypedAddsSiteCollector implements Collector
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
		return Expr::class;
	}

	/**
	 * @param Expr $node
	 * @return array{string, list<string>|string|null, bool}|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled || !$this->sites->expectsAny() || $scope->isInTrait()) {
			return null;
		}

		$key = $this->sites->wanted($scope->getFile(), $node);
		if ($key === null) {
			return null;
		}

		$type = $scope->getType($node);

		return [$key, TypedAddSites::describe($node, $type, $scope), TypedAddSites::mayBeComponent($type)];
	}

}
