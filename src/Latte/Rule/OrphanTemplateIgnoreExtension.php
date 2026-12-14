<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\OrphanTemplates;
use OriPhpstan\Nette\Latte\Includes\ProviderAvailabilityChecker;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use function in_array;

/**
 * Drops the findings of a template certainly reported as an orphan that rest on a render: its variables, the customs
 * and providers a render gives, and the blocks of a template rendering it.
 */
final class OrphanTemplateIgnoreExtension implements IgnoreErrorExtension
{

	public const RENDER_IDENTIFIERS = [
		ProviderAvailabilityChecker::IDENTIFIER,
		ProviderAvailabilityChecker::POSSIBLY_IDENTIFIER,
		'orisai.nette.latte.unknownFilter',
		'orisai.nette.latte.possiblyUnknownFilter',
		'orisai.nette.latte.possiblyUnknownFunction',
		'function.notFound',
		'orisai.nette.latte.possiblyUnknownMacro',
		'orisai.nette.latte.possiblyUnknownBlock',
	];

	public const VARIABLE_IDENTIFIERS = [
		PathVariableRule::UNDEFINED,
		PathVariableRule::POSSIBLY_UNDEFINED,
		'isset.variable',
		'empty.variable',
		'nullCoalesce.variable',
		'orisai.nette.latte.includeMissingVariable',
		'orisai.nette.latte.includePossiblyMissingVariable',
	];

	private OrphanTemplates $orphans;

	private LatteUniverse $universe;

	private TemplateEdgeIndex $index;

	public function __construct(OrphanTemplates $orphans, LatteUniverse $universe, TemplateEdgeIndex $index)
	{
		$this->orphans = $orphans;
		$this->universe = $universe;
		$this->index = $index;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		$file = $scope->getFile();
		$identifier = $error->getIdentifier();
		$render = in_array($identifier, self::RENDER_IDENTIFIERS, true);
		if (
			(!$render && !in_array($identifier, self::VARIABLE_IDENTIFIERS, true))
			|| !TemplatePath::is($file)
			|| !$this->orphans->isCertain($this->universe->relativePath($file))
		) {
			return false;
		}

		if ($render) {
			return true;
		}

		$declarations = $this->index->declarationsFor($file);

		return $declarations->getTemplateTypeClass() === null && $declarations->getParameters() === null;
	}

}
