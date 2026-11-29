<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Architecture;

use OriPhpstan\Nette\Tracing\Compose\BudgetListener;
use OriPhpstan\Nette\Tracing\Compose\CallableTarget;
use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\ConvergingState;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\ExpressionTypes;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\HandlerArguments;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Compose\PartitionedState;
use OriPhpstan\Nette\Tracing\Compose\PathObserver;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\TraceHooks;
use OriPhpstan\Nette\Tracing\Compose\TraceRecorder;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Compose\Values;
use OriPhpstan\Nette\Tracing\Debug\TraceLabeller;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Dispatch\DeclarationMemo;
use OriPhpstan\Nette\Tracing\Dispatch\DeclaredClasses;
use OriPhpstan\Nette\Tracing\Includes\IncludeAnswer;
use OriPhpstan\Nette\Tracing\Includes\IncludeReach;
use OriPhpstan\Nette\Tracing\Includes\IncludeResolver;
use OriPhpstan\Nette\Tracing\Includes\IncludeSite;
use OriPhpstan\Nette\Tracing\Ir\CallableCreation;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Model\BodyModelRegistry;
use OriPhpstan\Nette\Tracing\Model\BodyModels;
use OriPhpstan\Nette\Tracing\Model\FileBodyModels;
use OriPhpstan\Nette\Tracing\Model\ModelVocabulary;
use OriPhpstan\Nette\Tracing\Parse\RetainingParser;
use OriPhpstan\Nette\Tracing\Parse\SharedRichParser;
use OriPhpstan\Nette\Tracing\Summary\BodyCollector;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\Summary\MethodSummary;
use OriPhpstan\Nette\Tracing\Support\BootstrapFilesLoader;
use OriPhpstan\Nette\Tracing\Support\FileHashes;
use OriPhpstan\Nette\Tracing\Support\FirstPartyFileReader;
use OriPhpstan\Nette\Tracing\Support\ForkedRunner;
use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use OriPhpstan\Nette\Tracing\Support\PackageType;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use OriPhpstan\Nette\Tracing\Support\PhpstanRuntimeStubs;
use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;
use OriPhpstan\Nette\Tracing\Support\QuestionMemo;
use OriPhpstan\Nette\Tracing\Support\RerunValueExtension;
use OriPhpstan\Nette\Tracing\Support\RuntimeClasses;
use OriPhpstan\Nette\Tracing\Support\SourceTreeDigest;
use OriPhpstan\Nette\Tracing\Support\TestCode;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class TracingApiTest
{

	private const ROOT = 'OriPhpstan\Nette';

	public function testTheAreasUseOnlyTheTracingCoresPublicApi(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT))
			->excluding(Selector::inNamespace(self::ROOT . '\Tracing'))
			->shouldNotDependOn()
			->classes(Selector::inNamespace(self::ROOT . '\Tracing'))
			->excluding(
				Selector::classname(BudgetListener::class),
				Selector::classname(CallableTarget::class),
				Selector::classname(Composer::class),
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
				Selector::classname(TraceHooks::class),
				Selector::classname(TraceRecorder::class),
				Selector::classname(ValueId::class),
				Selector::classname(Values::class),
				Selector::classname(TraceLabeller::class),
				Selector::classname(CallResolver::class),
				Selector::classname(DeclarationMemo::class),
				Selector::classname(DeclaredClasses::class),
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
				Selector::classname(MethodSummaries::class),
				Selector::classname(MethodSummary::class),
				Selector::classname(BootstrapFilesLoader::class),
				Selector::classname(FileHashes::class),
				Selector::classname(FirstPartyFileReader::class),
				Selector::classname(ForkedRunner::class),
				Selector::classname(OpenQuestions::class),
				Selector::classname(PackageType::class),
				Selector::classname(PhpstanConfigSalt::class),
				Selector::classname(PhpstanRuntimeStubs::class),
				Selector::classname(ProjectInstalledVersions::class),
				Selector::classname(QuestionMemo::class),
				Selector::classname(RerunValueExtension::class),
				Selector::classname(RuntimeClasses::class),
				Selector::classname(SourceTreeDigest::class),
				Selector::classname(TestCode::class),
				Selector::classname(TokenFactsStore::class),
				Selector::classname(VendorBoundary::class),
			)
			->because(
				'the tracing core keeps its internals to itself; a new reach is a deliberate widening of its API',
			);
	}

}
