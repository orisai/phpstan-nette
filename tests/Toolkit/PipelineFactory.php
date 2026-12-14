<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\DeclarationConsistencyChecker;
use OriPhpstan\Nette\Latte\Includes\IncludeContractChecker;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\AnalysisPipeline;
use OriPhpstan\Nette\Latte\Postprocess\RichAttributeDecorator;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use function assert;

final class PipelineFactory
{

	/**
	 * An AnalysisPipeline over the test container's parser; without a project root an empty universe and without a
	 * store one that never exists, so anchors and the overlay do nothing.
	 */
	public static function create(
		?string $projectRoot = null,
		?SiteScopeStore $store = null,
		bool $narrowingEnabled = true,
		?CustomsHarvester $harvester = null,
		bool $providerScanEnabled = true
	): AnalysisPipeline
	{
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionSimpleParser');
		assert($parser instanceof Parser);

		$root = $projectRoot ?? '';
		$universe = new LatteUniverse($projectRoot === null ? [] : [$projectRoot], $root);
		$capturedOverlay = new CapturedOverlay(
			$store ?? new SiteScopeStore($root . '/__absent_sitescope_store__'),
			$narrowingEnabled,
		);

		return new AnalysisPipeline(
			$parser,
			TestAdapter::accessor($harvester),
			new TemplateEdgeIndex($universe, TestAdapter::accessor()),
			$universe,
			$capturedOverlay,
			new TypeDescriptionUnion(PHPStanTestCase::getContainer()->getByType(TypeStringResolver::class)),
			$narrowingEnabled,
			$harvester,
			null,
			false,
			$providerScanEnabled,
		);
	}

	/**
	 * A context resolver scoped to the caller's project root, uncached, with the production collaborator graph; the
	 * store defaults to one that never exists.
	 */
	public static function createContextResolver(
		string $projectRoot,
		?SiteScopeStore $store = null,
		bool $narrowingEnabled = true
	): ContextResolver
	{
		$universe = new LatteUniverse([$projectRoot], $projectRoot);

		return new ContextResolver(
			new TemplateEdgeIndex($universe, TestAdapter::accessor()),
			$universe,
			new CapturedOverlay(
				$store ?? new SiteScopeStore($projectRoot . '/__absent_sitescope_store__'),
				$narrowingEnabled,
			),
		);
	}

	/**
	 * An include contract checker over the caller's context resolver, which must be the instance that resolved the
	 * contexts, so cutCycleEdges() reflects its cuts.
	 */
	public static function createIncludeContractChecker(
		string $projectRoot,
		ContextResolver $contextResolver,
		?SiteScopeStore $store = null,
		bool $narrowingEnabled = true
	): IncludeContractChecker
	{
		$universe = new LatteUniverse([$projectRoot], $projectRoot);

		return new IncludeContractChecker(
			new TemplateEdgeIndex($universe, TestAdapter::accessor()),
			$universe,
			$contextResolver,
			PHPStanTestCase::getContainer()->getByType(TypeStringResolver::class),
			new CapturedOverlay(
				$store ?? new SiteScopeStore($projectRoot . '/__absent_sitescope_store__'),
				$narrowingEnabled,
			),
		);
	}

	/** A declaration consistency checker scoped to the caller's project root, uncached. */
	public static function createDeclarationConsistencyChecker(
		string $projectRoot,
		bool $allowNarrowingOverride = false
	): DeclarationConsistencyChecker
	{
		$universe = new LatteUniverse([$projectRoot], $projectRoot);

		return new DeclarationConsistencyChecker(
			new TemplateEdgeIndex($universe, TestAdapter::accessor()),
			PHPStanTestCase::getContainer()->getByType(TypeStringResolver::class),
			$allowNarrowingOverride,
		);
	}

	/**
	 * A template edge index scoped to the caller's project root, uncached, without a store by default, so the plain
	 * test container serves it.
	 */
	public static function createTemplateEdgeIndex(string $projectRoot): TemplateEdgeIndex
	{
		return new TemplateEdgeIndex(new LatteUniverse([$projectRoot], $projectRoot), TestAdapter::accessor());
	}

	/** A fresh site scope store, by default backed by a directory that never exists. */
	public static function createSiteScopeStore(string $projectRoot): SiteScopeStore
	{
		return new SiteScopeStore($projectRoot . '/__absent_sitescope_store__');
	}

	/**
	 * A rich attribute decorator over the test container's PhpParser\NodeVisitor extensions, which the core config
	 * registers as production does.
	 */
	public static function createRichAttributeDecorator(): RichAttributeDecorator
	{
		return new RichAttributeDecorator(PHPStanTestCase::getContainer());
	}

}
