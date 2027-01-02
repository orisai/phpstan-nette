<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Architecture;

use OriPhpstan\Trace\Compose\BudgetListener;
use OriPhpstan\Trace\Compose\CallableTarget;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\ConditionOutcomes;
use OriPhpstan\Trace\Compose\ConvergingState;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\HandlerArguments;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PartitionedState;
use OriPhpstan\Trace\Compose\PathObserver;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\PositionEffects;
use OriPhpstan\Trace\Compose\TerminatingOperations;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\TraceRecorder;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Debug\TraceDomain;
use OriPhpstan\Trace\Debug\TraceLabeller;
use OriPhpstan\Trace\Dispatch\ArgumentPassing;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Dispatch\DeclarationMemo;
use OriPhpstan\Trace\Dispatch\DeclaredClasses;
use OriPhpstan\Trace\Facts\Assumptions;
use OriPhpstan\Trace\Facts\Call;
use OriPhpstan\Trace\Facts\Declaration;
use OriPhpstan\Trace\Facts\NodeScopeWalk;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\ScopeStage;
use OriPhpstan\Trace\Facts\ScopeWalks;
use OriPhpstan\Trace\Facts\StatementPosition;
use OriPhpstan\Trace\Facts\StoppingPoint;
use OriPhpstan\Trace\Facts\Structure;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\FinalityAnswer;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use OriPhpstan\Trace\Includes\IncludeAnswer;
use OriPhpstan\Trace\Includes\IncludeReach;
use OriPhpstan\Trace\Includes\IncludeResolver;
use OriPhpstan\Trace\Includes\IncludeSite;
use OriPhpstan\Trace\Ir\CallableCreation;
use OriPhpstan\Trace\Ir\CallSite;
use OriPhpstan\Trace\Ir\Leaf;
use OriPhpstan\Trace\Model\BodyModelRegistry;
use OriPhpstan\Trace\Model\BodyModels;
use OriPhpstan\Trace\Model\FileBodyModels;
use OriPhpstan\Trace\Model\ModelVocabulary;
use OriPhpstan\Trace\Parse\RetainingParser;
use OriPhpstan\Trace\Parse\SharedRichParser;
use OriPhpstan\Trace\Summary\BodyCollector;
use OriPhpstan\Trace\Summary\BodyNodes;
use OriPhpstan\Trace\Summary\KeptItems;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Summary\MethodSummary;
use OriPhpstan\Trace\Summary\ScopeReach;
use OriPhpstan\Trace\Support\AbsentSymbols;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use OriPhpstan\Trace\Support\ComputedOnce;
use OriPhpstan\Trace\Support\DeclarationReads;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\FileRecords;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\FirstPartyFileReader;
use OriPhpstan\Trace\Support\ForkedRunner;
use OriPhpstan\Trace\Support\InstalledPackages;
use OriPhpstan\Trace\Support\NamedSymbols;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PackageTag;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\PhpDocTags;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use OriPhpstan\Trace\Support\QuestionMemo;
use OriPhpstan\Trace\Support\RerunValueExtension;
use OriPhpstan\Trace\Support\RuntimeClasses;
use OriPhpstan\Trace\Support\SentText;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use OriPhpstan\Trace\Support\SpawnedJob;
use OriPhpstan\Trace\Support\SpawnedRunner;
use OriPhpstan\Trace\Support\StoreDirectory;
use OriPhpstan\Trace\Support\TagDefinition;
use OriPhpstan\Trace\Support\TagRegistry;
use OriPhpstan\Trace\Support\TagViolation;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\Support\TokenFactsStore;
use OriPhpstan\Trace\Support\WrittenTag;
use OriPhpstan\Trace\Support\WrittenTags;
use OriPhpstan\Trace\VendorBoundary;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class TracingApiTest
{

	private const ROOT = 'OriPhpstan\Nette';

	private const TRACE = 'OriPhpstan\Trace';

	public function testTheAreasUseOnlyTheTracingCoresPublicApi(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT))
			->shouldNot()->dependOn()
			->classes(Selector::inNamespace(self::TRACE))
			->excluding(
				Selector::classname(BudgetListener::class),
				Selector::classname(CallableTarget::class),
				Selector::classname(Composer::class),
				Selector::classname(ConditionOutcomes::class),
				Selector::classname(ConvergingState::class),
				Selector::classname(DomainState::class),
				Selector::classname(ExpressionTypes::class),
				Selector::classname(Flow::class),
				Selector::classname(Frame::class),
				Selector::classname(HandlerArguments::class),
				Selector::classname(OpaqueCall::class),
				Selector::classname(PartitionedState::class),
				Selector::classname(PathObserver::class),
				Selector::classname(PathState::class),
				Selector::classname(PositionEffects::class),
				Selector::classname(TerminatingOperations::class),
				Selector::classname(TraceHooks::class),
				Selector::classname(TraceRecorder::class),
				Selector::classname(ValueId::class),
				Selector::classname(Values::class),
				Selector::classname(DumpedTrace::class),
				Selector::classname(TraceDomain::class),
				Selector::classname(TraceLabeller::class),
				Selector::classname(ArgumentPassing::class),
				Selector::classname(CallResolver::class),
				Selector::classname(DeclarationMemo::class),
				Selector::classname(DeclaredClasses::class),
				Selector::classname(Finality::class),
				Selector::classname(FinalityAnswer::class),
				Selector::classname(HierarchyAnswer::class),
				Selector::classname(IncludeAnswer::class),
				Selector::classname(IncludeReach::class),
				Selector::classname(IncludeResolver::class),
				Selector::classname(IncludeSite::class),
				Selector::classname(CallSite::class),
				Selector::classname(CallableCreation::class),
				Selector::classname(Leaf::class),
				Selector::classname(BodyModelRegistry::class),
				Selector::classname(BodyModels::class),
				Selector::classname(FileBodyModels::class),
				Selector::classname(ModelVocabulary::class),
				Selector::classname(RetainingParser::class),
				Selector::classname(SharedRichParser::class),
				Selector::classname(BodyCollector::class),
				Selector::classname(BodyNodes::class),
				Selector::classname(KeptItems::class),
				Selector::classname(MethodSummaries::class),
				Selector::classname(MethodSummary::class),
				Selector::classname(ScopeReach::class),
				Selector::classname(AbsentSymbols::class),
				Selector::classname(BootstrapFilesLoader::class),
				Selector::classname(ComputedOnce::class),
				Selector::classname(DeclarationReads::class),
				Selector::classname(FileHashes::class),
				Selector::classname(FileRecords::class),
				Selector::classname(FileReplacement::class),
				Selector::classname(FirstPartyFileReader::class),
				Selector::classname(ForkedRunner::class),
				Selector::classname(InstalledPackages::class),
				Selector::classname(NamedSymbols::class),
				Selector::classname(OpenQuestions::class),
				Selector::classname(PackageType::class),
				Selector::classname(PackageTag::class),
				Selector::classname(PhpDocTags::class),
				Selector::classname(PhpstanConfigSalt::class),
				Selector::classname(PhpstanRuntimeStubs::class),
				Selector::classname(ProjectInstalledVersions::class),
				Selector::classname(QuestionMemo::class),
				Selector::classname(RerunValueExtension::class),
				Selector::classname(RuntimeClasses::class),
				Selector::classname(SentText::class),
				Selector::classname(SourceTreeDigest::class),
				Selector::classname(SpawnedJob::class),
				Selector::classname(SpawnedRunner::class),
				Selector::classname(StoreDirectory::class),
				Selector::classname(TagDefinition::class),
				Selector::classname(TagRegistry::class),
				Selector::classname(TagViolation::class),
				Selector::classname(TestCode::class),
				Selector::classname(TokenFactsStore::class),
				Selector::classname(WrittenTag::class),
				Selector::classname(WrittenTags::class),
				Selector::classname(VendorBoundary::class),
				Selector::classname(Assumptions::class),
				Selector::classname(Call::class),
				Selector::classname(Declaration::class),
				Selector::classname(Reason::class),
				Selector::classname(ScopePass::class),
				Selector::classname(ScopeStage::class),
				Selector::classname(ScopeWalks::class),
				Selector::classname(NodeScopeWalk::class),
				Selector::classname(StatementPosition::class),
				Selector::classname(StoppingPoint::class),
				Selector::classname(Structure::class),
				Selector::classname(Tier::class),
				Selector::classname(VariableEffect::class),
				Selector::classname(VariableEffects::class),
			)
			->because(
				'the tracing core keeps its internals to itself; a new reach is a deliberate widening of its API',
			);
	}

}
