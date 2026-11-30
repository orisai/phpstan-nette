<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_fill_keys;
use function dirname;
use function ksort;
use function preg_match_all;
use function str_replace;
use function strlen;
use function substr;

// Every in-process memo of a value derived from an answer goes through Tracing\Support\QuestionMemo (forms.md, "No
// answer depends on which ran first"). Which array property is such a memo is no static fact, so every empty-initialised
// private array property of the tracing, forms, component-tree and Latte bridge namespaces is listed here with why it is
// none or how it keeps the questions' rules: a new one, or one removed, fails until it is decided.
final class AnswerMemoPropertiesTest extends BaseTestCase
{

	private const DIRECTORIES = [
		'Tracing',
		'Forms/Tracing',
		'Forms/Component',
		'Component/Tracing',
		'Component/Tree',
		'NetteTracing',
		'LatteForms',
		'Latte/Bridge',
	];

	private const PER_TRACE = 'per trace: the object lives for one trace, fire or file walk and is dropped with it';

	private const BOOKKEEPING = "the open questions' own bookkeeping";

	private const ANSWERS = 'answers of the open questions, kept by their rules (OpenQuestions: provisional, cuts, cycles)';

	private const INPUT_ONLY = 'input-only: parse, reflection or file facts, no answer of a question (audit of 2026-11-29)';

	private const IN_PROGRESS = 'the asks in progress of a resolution, empty between asks';

	private const READ_LOG = 'what the running computation read, recorded for its dependencies, no answer';

	public function testEveryArrayPropertyOfTheAnsweringNamespacesIsDecided(): void
	{
		$src = dirname(__DIR__, 3) . '/src/';
		$found = [];
		foreach (self::DIRECTORIES as $directory) {
			$root = $directory === 'Tracing' ? SourceTreeDigest::traceSources() : $src . $directory;
			foreach (Finder::findFiles('*.php')->from($root) as $file) {
				$path = $directory . '/' . str_replace('\\', '/', substr((string) $file, strlen($root) + 1));
				preg_match_all(
					'~^\s*private (?:static )?array \$(\w+) = \[\];~m',
					FileSystem::read((string) $file),
					$matches,
				);
				foreach ($matches[1] as $property) {
					$found[$path][] = $property;
				}
			}
		}

		$listed = [];
		foreach (self::decided() as $path => $properties) {
			foreach ($properties as $property => $reason) {
				self::assertNotSame('', $reason);
				$listed[$path][] = $property;
			}
		}

		ksort($found);
		ksort($listed);
		self::assertSame($listed, $found);
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private static function decided(): array
	{
		return [
			'Component/Tracing/AccessorCallVisitor.php' => ['bodies' => self::PER_TRACE],
			'Component/Tracing/AttachmentTraceHooks.php' => array_fill_keys(
				['includeReaches', 'mentions', 'leaves', 'verdicts', 'reads'],
				self::PER_TRACE,
			),
			'Component/Tracing/AttachmentTracer.php' => array_fill_keys(
				['traces', 'judged'],
				'traces of the attachment domain, which asks no question (audit of 2026-11-29)',
			),
			'Component/Tracing/ChildAnswerStore.php' => ['absentNamed' => self::INPUT_ONLY],
			'Component/Tracing/Events/CrossClassEventHandlers.php' => ['supertypes' => self::INPUT_ONLY],
			'Component/Tracing/Events/EventAppendIndex.php' => ['files' => self::INPUT_ONLY],
			'Component/Tracing/Events/ResolvedAppendStore.php' => [
				'resolved' => 'resolutions kept only with no question cut beneath them (follow-ups, order-independence)',
			],
			'Component/Tracing/StatementMentions.php' => array_fill_keys(
				['escaping', 'stores', 'functionCalls', 'magicFetches', 'poisoned', 'conditional'],
				self::PER_TRACE,
			),
			'Component/Tracing/TracedComponentChildren.php' => array_fill_keys(
				['answers', 'provisional', 'cutOf', 'dependencies', 'traced'],
				self::ANSWERS,
			),
			'Component/Tree/ChildExistence.php' => ['profiles' => self::INPUT_ONLY],
			'Component/Tree/ComponentReadTypeResolver.php' => array_fill_keys(
				['resolving', 'fromMixed'],
				'resolving: the asks in progress of a resolution, empty between asks; fromMixed: a mark of the PHPStan walk of one file',
			),
			'Component/Tree/HandlerSenders.php' => ['paths' => self::INPUT_ONLY],
			'Forms/Component/AnalysedPaths.php' => ['memo' => self::INPUT_ONLY],
			'Forms/Component/ComponentAccessTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php' => ['declaredReturnTypeNames' => self::INPUT_ONLY],
			'Forms/Component/ContainerModel.php' => array_fill_keys(
				['fileClassesCache', 'methodBodyNodeCache'],
				'parse caches of the current file (fileClassesCache, methodBodyNodeCache)',
			),
			'Forms/Component/FormControlGetValueTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'Forms/Tracing/BodyPositions.php' => array_fill_keys(['reached', 'returned', 'thrown'], self::PER_TRACE),
			'Forms/Tracing/FieldRecord.php' => array_fill_keys(
				['factories', 'written', 'items', 'rules', 'enums', 'variables', 'clicks', 'handlers', 'calls', 'someCalls'],
				'a value of the forms domain\'s state',
			),
			'Forms/Tracing/FiredHandlerArguments.php' => array_fill_keys(['arguments', 'readFiles'], self::PER_TRACE),
			'Forms/Tracing/FormShapeProjection.php' => ['rowSubmitters' => self::PER_TRACE],
			'Forms/Tracing/FormsTraceHooks.php' => array_fill_keys(
				['rowFactories', 'registering', 'probed', 'typedFiles', 'attaching', 'tags'],
				self::PER_TRACE,
			),
			'Forms/Tracing/TracedFormShapes.php' => [
				'returned' => 'a side output of the trace memo (trace()), written whenever the trace runs',
				'answers' => self::ANSWERS,
				'factories' => self::INPUT_ONLY,
				'provisional' => self::ANSWERS,
				'provisionalBodies' => self::ANSWERS,
				'retries' => self::ANSWERS,
				'cycleAnswers' => self::ANSWERS,
				'completed' => self::ANSWERS,
				'cutOf' => self::ANSWERS,
				'absentNamed' => self::INPUT_ONLY,
				'rowFiles' => self::READ_LOG,
				'bodies' => self::ANSWERS,
			],
			'Latte/Bridge/AbsentClassLog.php' => ['frames' => self::READ_LOG],
			'Latte/Bridge/LifecycleSiteFacts.php' => array_fill_keys(
				['layouts', 'setFiles', 'mutations', 'views', 'entries', 'formulaViews', 'unsentSetups'],
				self::PER_TRACE,
			),
			'Latte/Bridge/PhpFactsCache.php' => array_fill_keys(
				['inProcessCache', 'probedThisRun'],
				'facts envelopes, not kept with a question cut beneath them (PhpFactsCache)',
			),
			'Latte/Bridge/TemplateProperties/FileUses.php' => array_fill_keys(
				[
					'named',
					'typeNames',
					'creations',
					'returnTypes',
					'uses',
					'imports',
					'properties',
					'methodReturns',
					'writeTargets',
					'attachedTo',
					'classFilters',
				],
				self::INPUT_ONLY,
			),
			'Latte/Bridge/TemplateProperties/TemplatePropertyJudge.php' => [
				'files' => self::INPUT_ONLY,
				'fileUses' => self::INPUT_ONLY,
				'attachments' => 'the build\'s attachment verdicts over its files, dropped when the build ends',
				'subclasses' => 'the build\'s concrete subclasses of a template class over its files, dropped when the build ends',
			],
			'Latte/Bridge/Tracing/AssignedValueTyper.php' => array_fill_keys(
				['resolving', 'provisional', 'locals', 'declared'],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/LatteTraceHooks.php' => array_fill_keys(
				['readSet', 'valueDependencies', 'memo', 'opaque', 'handsOver', 'anywhereSites', 'renderSites', 'bodies', 'sites'],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/RenderContextTracer.php' => array_fill_keys(
				[
					'renderTargetOpeners',
					'openedFiles',
					'renderTargets',
					'located',
					'endContexts',
					'bodies',
					'lifecycleStates',
					'lifecycleSites',
				],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/ScopeValueTyper.php' => array_fill_keys(
				['bodies', 'contextual', 'parsed'],
				'scope passes kept by the open questions\' rules (consulted questions, cuts, taint)',
			),
			'Latte/Bridge/Tracing/TemplateEffects.php' => array_fill_keys(
				['engineValues', 'origins', 'located', 'freshCreations'],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/TemplatePathResolver.php' => ['readSet' => self::PER_TRACE],
			'Latte/Bridge/ValueDependencyLog.php' => array_fill_keys(['frames', 'current'], self::READ_LOG),
			'LatteForms/FormMacroCollector.php' => ['sitesByPath' => self::INPUT_ONLY],
			'LatteForms/FormMacroTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'NetteTracing/ComponentTree/ComponentTreeModel.php' => array_fill_keys(
				['writes', 'definitions'],
				self::PER_TRACE,
			),
			'NetteTracing/ComponentTree/ComponentTreeTraceHooks.php' => array_fill_keys(
				['constructions', 'stores', 'generated', 'keptProperties'],
				self::PER_TRACE,
			),
			'NetteTracing/NetteModel.php' => array_fill_keys(
				['earlyTerminating', 'earlyTerminatingByMethod'],
				self::INPUT_ONLY,
			),
			'NetteTracing/SmartObjectEvents.php' => array_fill_keys(['handlers', 'files', 'values'], self::PER_TRACE),
			'Tracing/Compose/CallableComposition.php' => array_fill_keys(
				['callables', 'createdByCall', 'synthesized', 'assignedOnce', 'storeSites'],
				self::PER_TRACE,
			),
			'Tracing/Compose/Composer.php' => array_fill_keys(
				[
					'stack',
					'vendorStack',
					'entered',
					'called',
					'readFiles',
					'never',
					'live',
					'callbacks',
					'callbackCalls',
					'neverReturning',
					'environments',
					'tries',
					'hookCalls',
					'iterated',
					'scopeAccess',
					'includeReaches',
					'magicAccesses',
					'hookMethods',
				],
				self::PER_TRACE,
			),
			'Tracing/Compose/Flow.php' => array_fill_keys(['buckets', 'partitions'], self::PER_TRACE),
			'Tracing/Compose/Frame.php' => ['boundLocals' => self::PER_TRACE],
			'Tracing/Compose/PathState.php' => ['localsKeys' => self::PER_TRACE],
			'Tracing/Debug/TraceRecording.php' => array_fill_keys(
				['events', 'origins', 'resolutions', 'targetMethods', 'entered', 'isTarget', 'dumps'],
				self::PER_TRACE,
			),
			'Tracing/Dispatch/DeclarationMemo.php' => ['entries' => self::INPUT_ONLY],
			'Tracing/Dispatch/DeclaredClasses.php' => array_fill_keys(
				['readFiles', 'assigned', 'recordings'],
				self::PER_TRACE,
			),
			'Tracing/Includes/IncludeResolvers.php' => ['answers' => self::INPUT_ONLY],
			'Tracing/Parse/SharedRichParser.php' => array_fill_keys(
				['retained', 'recent', 'sourceBytes', 'owners'],
				self::INPUT_ONLY,
			),
			'Tracing/Summary/MethodSummaries.php' => array_fill_keys(
				[
					'analysedPaths',
					'parsed',
					'methodNodesByFile',
					'methodNodesByLineAndName',
					'functionNodesByFile',
					'scriptNodes',
					'summaries',
					'collected',
					'modelOf',
				],
				self::INPUT_ONLY,
			),
			'Tracing/Support/FileHashes.php' => ['hashes' => self::INPUT_ONLY],
			'Tracing/Support/ForkedRunner.php' => ['workerFailures' => 'the failures of the parallel workers of one build'],
			'Tracing/Support/OpenQuestions.php' => array_fill_keys(
				[
					'keys',
					'questions',
					'guards',
					'guardOpen',
					'tainted',
					'lastTaint',
					'consulted',
					'open',
					'cycleOf',
					'cycles',
					'cutBeneath',
					'lastCut',
					'lastRaised',
				],
				self::BOOKKEEPING,
			) + ['computations' => 'how many values each store computed, a debug count'],
			'Tracing/Support/ProjectInstalledVersions.php' => ['instances' => self::INPUT_ONLY],
			'Tracing/Support/QuestionMemo.php' => ['entries' => self::BOOKKEEPING],
			'Tracing/Support/TestCode.php' => array_fill_keys(['paths', 'tests'], self::INPUT_ONLY),
			'Tracing/Support/TokenFactsStore.php' => array_fill_keys(['computed', 'memo'], self::INPUT_ONLY),
			'Tracing/VendorBoundary.php' => array_fill_keys(['firstParty', 'readable'], self::INPUT_ONLY),
		];
	}

}
