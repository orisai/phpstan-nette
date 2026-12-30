<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;

/**
 * Collects the {templateType} declaration of every analysed template, an absent one included, for the template-type
 * checks run on the merged collected data.
 *
 * @implements Collector<FileNode, array{path: string, class: string|null, line: int}>
 */
final class LatteTemplateTypeDeclarationCollector implements Collector
{

	private TemplateEdgeIndex $edgeIndex;

	private LatteUniverse $universe;

	private bool $enabled;

	private bool $discoveryStoreEnabled;

	public function __construct(ConfigurationGuard $guard, TemplateEdgeIndex $edgeIndex, LatteUniverse $universe)
	{
		$this->edgeIndex = $edgeIndex;
		$this->universe = $universe;
		$this->enabled = $guard->isLatteEnabled();
		$this->discoveryStoreEnabled = $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @return array{path: string, class: string|null, line: int}|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		if (!$this->enabled || !$this->discoveryStoreEnabled) {
			return null;
		}

		$file = $scope->getFile();
		if (!TemplatePath::is($file)) {
			return null;
		}

		$declarations = $this->edgeIndex->findDeclarations($file);
		if ($declarations === null) {
			return null;
		}

		return SentText::encode([
			'path' => $this->universe->relativePath($file),
			'class' => $declarations->getTemplateTypeClass(),
			'line' => $declarations->getTemplateTypeLine() ?? 1,
		]);
	}

}
