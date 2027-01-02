<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Architecture;

use OriPhpstan\Nette\Component\Access\TemplateActors;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Graph\RegisteringMethodName;
use OriPhpstan\Nette\Forms\Rule\ReadConditions;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shape\VariantTip;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Contradictions\ContradictedDeclarations;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Forms\MissingFormCollector;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\ReachingRenderers;
use OriPhpstan\Nette\Latte\Includes\RendererExpressions;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\FormCheckMarker;
use OriPhpstan\Nette\Latte\Postprocess\FormTagMarker;
use OriPhpstan\Nette\Latte\Rule\LatteAnalyzedFileMarkerCollector;
use OriPhpstan\Nette\Latte\Rule\LatteProvenanceTipRule;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Latte\Throws\TemplateThrows;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class LayeringTest
{

	private const ROOT = 'OriPhpstan\Nette';

	private const TRACE = 'OriPhpstan\Trace';

	public function testTheNetteTracingDependsOnNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\NetteTracing'))
			->shouldNot()->dependOn()
			->classes(
				...self::areas(
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
					'Forms',
					'Dic',
					'DicTracing',
					'Configuration',
					'Support',
					'Link',
				),
			)
			->because('the Nette tracing extends the core for nette/application only');
	}

	public function testTheNetteTracingReadsOnlyTheVendorFactsOfComponents(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\NetteTracing'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component'))
			->excluding(
				Selector::inNamespace(self::ROOT . '\Component\Model'),
				Selector::inNamespace(self::ROOT . '\Component\Shape'),
			)
			->because('the component tree model reads the tables of nette/component-model, never a component feature');
	}

	public function testTheComponentModelTablesDependOnNothingButTheSharedShape(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component\Model'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::ROOT))
			->excluding(
				Selector::inNamespace(self::ROOT . '\Component\Model'),
				Selector::inNamespace(self::ROOT . '\Component\Shape'),
				Selector::inNamespace(self::ROOT . '\Support'),
			)
			->because(
				'the vendor facts of nette/component-model are read by the Nette tracing, components and forms alike',
			);
	}

	public function testSupportDependsOnNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Support'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::TRACE), ...self::areas(
				'Component',
				'Configuration',
				'Dic',
				'DicTracing',
				'Forms',
				'Latte',
				'LatteComponent',
				'LatteForms',
				'LatteLink',
				'Link',
				'NetteTracing',
			))
			->excluding(
				Selector::inNamespace(self::TRACE . '\Support'),
				Selector::inNamespace(self::TRACE . '\Facts'),
				Selector::classname(self::TRACE . '\Dispatch\ArgumentPassing'),
			)
			->because(
				'support code is shared by every area; it may ask the tracing core\'s facts of variables and what a call'
					. ' does to its arguments',
			);
	}

	public function testDicDependsOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Dic'))
			->shouldNot()->dependOn()
			->classes(
				Selector::inNamespace(self::TRACE),
				...self::areas(
					'Component',
					'DicTracing',
					'Forms',
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
					'Link',
					'NetteTracing',
				),
			)
			->excluding(Selector::inNamespace(self::TRACE . '\Support'))
			->because('the DI analysis stands alone');
	}

	public function testTheDiTracingBridgeJoinsOnlyTheDiAnalysisAndTheNetteTracing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\DicTracing'))
			->shouldNot()->dependOn()
			->classes(
				...self::areas(
					'Component',
					'Configuration',
					'Forms',
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
				),
			)
			->because('the bridge reads the compiled containers for the Nette tracing; neither depends on the other');
	}

	public function testFormsDependNeitherOnLatteNorOnTheBridgeNorOnTheTracing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->excluding(Selector::inNamespace(self::ROOT . '\Forms\Tracing'))
			->shouldNot()->dependOn()
			->classes(
				Selector::inNamespace(self::TRACE),
				...self::areas(
					'Dic',
					'DicTracing',
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
					'NetteTracing',
				),
			)
			->excluding(
				Selector::inNamespace(self::TRACE . '\Support'),
				Selector::inNamespace(self::TRACE . '\Facts'),
				Selector::inNamespace(self::TRACE . '\Hierarchy'),
				Selector::classname(self::TRACE . '\VendorBoundary'),
			)
			->because(
				'forms build on components and are independent of Latte; the bridge builds on both, every store '
					. 'shares the bookkeeping of the open questions, and the read point asks the general semantics of '
					. 'variables of the tracing core\'s facts, the closed project\'s class hierarchy and the first-party'
					. ' boundary',
			);
	}

	public function testTheFormsDomainDependsNeitherOnLatteNorOnTheBridges(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms\Tracing'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Dic', 'DicTracing', 'Latte', 'LatteComponent', 'LatteForms', 'LatteLink'))
			->because('the forms domain extends the tracing core for forms only; the bridges read its answers');
	}

	public function testFormsReadTheFormsDomainOnlyThroughItsAnswers(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->excluding(Selector::inNamespace(self::ROOT . '\Forms\Tracing'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::ROOT . '\Forms\Tracing'))
			->because(
				'the traced form shapes are answered through Forms\Shapes\FormShapes, which names no tracing type',
			);
	}

	public function testComponentsDependOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component'))
			->shouldNot()->dependOn()
			->classes(
				...self::areas(
					'Dic',
					'DicTracing',
					'Forms',
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
					'Link',
				),
			)
			->because(
				'forms are built on components and templates read them through the bridge, never the opposite way',
			);
	}

	public function testLinksDependOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Link'))
			->shouldNot()->dependOn()
			->classes(
				Selector::inNamespace(self::TRACE),
				...self::areas(
					'Component',
					'Dic',
					'DicTracing',
					'Forms',
					'Latte',
					'LatteComponent',
					'LatteForms',
					'LatteLink',
					'NetteTracing',
				),
			)
			->excluding(
				Selector::inNamespace(self::TRACE . '\Support'),
				Selector::inNamespace(self::TRACE . '\Hierarchy'),
			)
			->because('links read only nette/application and the closed project\'s class hierarchy');
	}

	public function testTemplateLinksJoinOnlyLinksAndTheTemplates(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteLink'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component', 'Dic', 'DicTracing', 'Forms', 'LatteForms', 'NetteTracing'))
			->because('a template link is judged by the links area over the classes rendering the template');
	}

	public function testOnlyTheAttachmentDomainOfComponentsExtendsTheTracing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component'))
			->excluding(Selector::inNamespace(self::ROOT . '\Component\Tracing'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::TRACE), ...self::areas('NetteTracing'))
			->excluding(
				Selector::inNamespace(self::TRACE . '\Support'),
				Selector::inNamespace(self::TRACE . '\Facts'),
				Selector::inNamespace(self::TRACE . '\Hierarchy'),
				Selector::classname(self::TRACE . '\VendorBoundary'),
			)
			->because(
				'the attachment domain extends the tracing core; the rest of the component area reads its facts and answers'
				. ' (the class hierarchy\'s among them) and its first-party boundary',
			);
	}

	public function testTheCrossClassEventHandlersReadTheTreeOnlyThroughItsAnswers(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component\Tracing\Events'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::ROOT . '\Component\Tracing'))
			->excluding(Selector::inNamespace(self::ROOT . '\Component\Tracing\Events'))
			->because(
				'the handlers other classes append are an event source of the Nette tracing, reading the tree through '
				. 'Component\Tree\ComponentChildren, never the attachment or the tree domain',
			);
	}

	public function testTheComponentAddsReadTheTreeOnlyThroughItsAnswers(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component\Adds'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component\Tracing'))
			->because(
				'the adds first-party code makes are plain facts of its syntax, resolved through reflection and '
				. 'Component\Tree\ComponentChildren, never through a trace',
			);
	}

	public function testFormsDoNotReachTheAttachmentDomain(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component\Tracing'))
			->because('forms build on the component model, the attachment domain is the rule\'s');
	}

	public function testFormsPlugIntoComponentTypesOnlyThroughTheirNarrowing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component\Tree'))
			->excluding(
				Selector::classname(self::ROOT . '\Component\Tree\ChildExistence'),
				Selector::classname(self::ROOT . '\Component\Tree\ChildAdds'),
				Selector::classname(self::ROOT . '\Component\Tree\ClonedChildren'),
				Selector::classname(self::ROOT . '\Component\Tree\ExistenceVerdict'),
				Selector::classname(self::ROOT . '\Component\Tree\OverriddenReads'),
				Selector::classname(self::ROOT . '\Component\Tree\PendingJudgement'),
			)
			->because(
				'a read of a child is typed by the component area; forms narrow their own carrier through Component\Type'
				. ' and judge a read of a form instance only through the existence judgement',
			);
	}

	public function testLatteDependsNeitherOnFormsNorOnTheBridgeNorOnDi(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Dic', 'DicTracing', 'Forms', 'LatteComponent', 'LatteForms', 'LatteLink'))
			->because('Latte is independent of forms and of the component model, the bridges build on both');
	}

	public function testLatteUsesOnlyTheSharedShapeOfComponents(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component'))
			->excluding(Selector::inNamespace(self::ROOT . '\Component\Shape'))
			->because('Latte shares only the presence certainty and the component path syntax with components');
	}

	public function testOnlyTheVersionAdaptersReadTheFormMacroSites(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->excluding(
				Selector::inNamespace(self::ROOT . '\Latte\Forms'),
				Selector::inNamespace(self::ROOT . '\Latte\Version'),
			)
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::ROOT . '\Latte\Forms'))
			->because(
				'the form-macro sites are the bridge\'s, extracted in the version adapters\' own traversal; Latte reads none of them',
			);
	}

	public function testTheBridgeDependsOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteForms'))
			->shouldNot()->dependOn()
			->classes(
				Selector::inNamespace(self::TRACE),
				...self::areas('Dic', 'DicTracing', 'LatteComponent', 'NetteTracing'),
			)
			->excluding(Selector::inNamespace(self::TRACE . '\Support'))
			->because(
				'the bridge joins Latte templates and form shapes only, keeping its answers by the open questions',
			);
	}

	public function testTheBridgeReachesLatteOnlyThroughItsExtensionPoints(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteForms'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Latte'))
			->excluding(
				Selector::classname(ComponentNameSyntax::class),
				Selector::classname(ContradictedDeclarations::class),
				Selector::classname(ControlReference::class),
				Selector::classname(DiscoveryStore::class),
				Selector::classname(ExistenceGuard::class),
				Selector::classname(ExistenceProof::class),
				Selector::classname(FormCheckMarker::class),
				Selector::classname(FormOutlet::class),
				Selector::classname(FormRegion::class),
				Selector::classname(FormSite::class),
				Selector::classname(FormTagMarker::class),
				Selector::classname(Helpers::class),
				Selector::classname(IncludeTarget::class),
				Selector::classname(LatteAnalysisCache::class),
				Selector::classname(LatteAnalyzedFileMarkerCollector::class),
				Selector::classname(LatteUniverse::class),
				Selector::classname(LatteVersionAdapterAccessor::class),
				Selector::classname(MissingFormCollector::class),
				Selector::classname(ReachingRenderers::class),
				Selector::classname(RendererExpressions::class),
				Selector::classname(ScriptUnit::class),
				Selector::classname(TemplateEdgeIndex::class),
				Selector::classname(TemplateNeighbourhood::class),
				Selector::classname(TemplatePath::class),
			)
			->because('the bridge uses the services and facts Latte offers, never its internals');
	}

	public function testTheBridgeReachesFormsOnlyThroughItsExtensionPoints(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteForms'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Forms'))
			->excluding(
				Selector::classname(FormReplicatorType::class),
				Selector::classname(FormShape::class),
				Selector::classname(FormShapeProjector::class),
				Selector::classname(FormShapeType::class),
				Selector::classname(FormShapes::class),
				Selector::classname(FormShapeCache::class),
				Selector::classname(RegisteringMethodName::class),
				Selector::classname(ReadConditions::class),
				Selector::classname(ReplicatorShape::class),
				Selector::classname(ReturnShapeSupport::class),
				Selector::classname(ShapeOrigin::class),
				Selector::classname(ShapePath::class),
				Selector::classname(UnknownReason::class),
				Selector::classname(VariantTip::class),
			)
			->because('the bridge uses the shapes and the traced forms Forms offers, never its internals');
	}

	public function testTheComponentLatteBridgeDependsOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteComponent'))
			->shouldNot()->dependOn()
			->classes(
				Selector::inNamespace(self::TRACE),
				...self::areas('Dic', 'DicTracing', 'Forms', 'LatteForms', 'LatteLink', 'NetteTracing'),
			)
			->excluding(Selector::inNamespace(self::TRACE . '\Support'))
			->because('the bridge joins Latte templates and the component model only');
	}

	public function testTheComponentLatteBridgeReadsComponentsThroughTheirAnswers(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteComponent'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Component'))
			->excluding(
				Selector::inNamespace(self::ROOT . '\Component\Shape'),
				Selector::inNamespace(self::ROOT . '\Component\Tree'),
				Selector::inNamespace(self::ROOT . '\Component\Type'),
				Selector::classname(TemplateActors::class),
			)
			->because('the bridge asks the component area\'s answers, never the trace or the adds behind them');
	}

	public function testTheComponentLatteBridgeReachesLatteOnlyThroughItsExtensionPoints(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\LatteComponent'))
			->shouldNot()->dependOn()
			->classes(...self::areas('Latte'))
			->excluding(
				Selector::classname(ReachingRenderers::class),
				Selector::classname(Helpers::class),
				Selector::classname(LatteProvenanceTipRule::class),
				Selector::classname(LatteUniverse::class),
				Selector::classname(MissingFormCollector::class),
				Selector::classname(TemplateEdgeIndex::class),
				Selector::classname(TemplatePath::class),
				Selector::classname(TemplateThrows::class),
			)
			->because(
				'the bridge reads the renderers Latte resolves for a template and a line\'s provenance, never its internals',
			);
	}

	public function testTheConfigurationBaseKnowsNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Configuration'))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::TRACE), ...self::areas(
				'Component',
				'Dic',
				'DicTracing',
				'Forms',
				'Latte',
				'LatteComponent',
				'LatteForms',
				'LatteLink',
				'NetteTracing',
				'Support',
			))
			->because('each area contributes its own configuration checks to the base');
	}

	public function testTheLibraryNeverDependsOnItsTests(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace('Tests\OriPhpstan\Nette'))
			->because('tests are not shipped');
	}

	/**
	 * @return list<SelectorInterface>
	 */
	private static function areas(string ...$areas): array
	{
		$selectors = [];
		foreach ($areas as $area) {
			$selectors[] = Selector::inNamespace(self::ROOT . '\\' . $area);
		}

		return $selectors;
	}

}
