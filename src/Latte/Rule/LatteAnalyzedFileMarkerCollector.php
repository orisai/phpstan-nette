<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;

/**
 * Marks every analysed template, for the narrowing writer and the discovery-store readers.
 *
 * @implements Collector<FileNode, string>
 */
final class LatteAnalyzedFileMarkerCollector implements Collector
{

	private LatteUniverse $universe;

	private bool $enabled;

	private bool $discoveryStoreEnabled;

	public function __construct(ConfigurationGuard $guard, LatteUniverse $universe)
	{
		$this->universe = $universe;
		$this->enabled = $guard->isLatteNarrowingEnabled();
		$this->discoveryStoreEnabled = $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @return string|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		if (!$this->enabled && !$this->discoveryStoreEnabled) {
			return null;
		}

		$file = $scope->getFile();
		if (!TemplatePath::is($file)) {
			return null;
		}

		return SentText::encode($this->universe->relativePath($file));
	}

}
