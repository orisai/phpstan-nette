<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_fill_keys;
use function dirname;
use function ksort;
use function preg_match_all;
use function str_replace;
use function strlen;
use function substr;

/**
 * Lists every empty-initialised private array property of the forms, component-tree and Latte bridge namespaces with
 * why it is no answer memo or how it keeps QuestionMemo's rules.
 */
final class AnswerMemoPropertiesTest extends BaseTestCase
{

	private const DIRECTORIES = [
		'Forms/Tracing',
		'Forms/Component',
		'Component/Tracing',
		'Component/Tree',
		'NetteTracing',
		'LatteForms',
		'Latte/Bridge',
	];

	private const PER_TRACE = 'per trace: the object lives for one trace, fire or file walk and is dropped with it';

	private const ANSWERS = 'answers of the open questions, kept by their rules (OpenQuestions: provisional, cuts, cycles)';

	private const INPUT_ONLY = 'input-only: parse, reflection or file facts, no answer of a question (audit of 2026-11-29)';

	private const IN_PROGRESS = 'the asks in progress of a resolution, empty between asks';

	private const READ_LOG = 'what the running computation read, recorded for its dependencies, no answer';

	public function testEveryArrayPropertyOfTheAnsweringNamespacesIsDecided(): void
	{
		$src = dirname(__DIR__, 3) . '/src/';
		$found = [];
		foreach (self::DIRECTORIES as $directory) {
			$root = $src . $directory;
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
				[
					'includeReaches',
					'mentions',
					'leaves',
					'verdicts',
					'reads',
					'clones',
					'deferred',
					'outcomes',
					'detaches',
					'detaching',
				],
				self::PER_TRACE,
			),
			'Component/Tracing/AttachmentTracer.php' => array_fill_keys(
				['traces', 'judged', 'constructions'],
				'traces of the attachment domain, which asks no question (audit of 2026-11-29)',
			) + ['scripts' => 'input-only: the construction scripts kept alive for the method summaries keyed by node identity'],
			'Component/Tracing/ChildAnswerStore.php' => [
				'currentValues' => 'the values of the run, as PHPStan reads them once per run (ValueDependencyLog\'s current)',
				'absentNamed' => self::INPUT_ONLY,
			],
			'Component/Tracing/ConstructionObserver.php' => ['reached' => self::PER_TRACE],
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
			'Component/Tree/ClonedChildren.php' => ['detaching' => self::INPUT_ONLY],
			'Component/Tree/ComponentRemovalCollector.php' => array_fill_keys(
				['receivers', 'arguments'],
				'parse facts of the files the analysed file runs, dropped with the next analysed file',
			),
			'Component/Tree/ComponentReadTypeResolver.php' => array_fill_keys(
				['resolving', 'fromMixed'],
				'resolving: the asks in progress of a resolution, empty between asks; fromMixed: a mark of the PHPStan walk of one file',
			),
			'Component/Tree/HandlerSenders.php' => ['paths' => self::INPUT_ONLY],
			'Component/Tree/OverriddenReads.php' => ['methods' => self::INPUT_ONLY],
			'Forms/Component/AnalysedPaths.php' => ['memo' => self::INPUT_ONLY],
			'Forms/Component/ComponentAccessTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php' => ['declaredReturnTypeNames' => self::INPUT_ONLY],
			'Forms/Component/ContainerModel.php' => array_fill_keys(
				['fileClassesCache', 'methodBodyNodeCache', 'ownerAndEnclosingCache'],
				'parse caches of the current file (fileClassesCache, methodBodyNodeCache, ownerAndEnclosingCache)',
			),
			'Forms/Component/FormControlGetValueTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'Forms/Component/Subtypes.php' => array_fill_keys(['supertypes', 'known'], self::INPUT_ONLY),
			'Forms/Tracing/AddConditions.php' => ['read' => self::PER_TRACE],
			'Forms/Tracing/BodyPositions.php' => array_fill_keys(
				['reached', 'results', 'returned', 'thrown'],
				self::PER_TRACE,
			),
			'Forms/Tracing/FieldRecord.php' => array_fill_keys(
				['factories', 'written', 'filtered', 'items', 'rules', 'enums', 'variables', 'clicks', 'handlers', 'calls', 'someCalls'],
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
				'outside' => 'what a method adds to components by name, kept only settled',
				'storedCycles' => self::ANSWERS,
				'storedValidations' => self::ANSWERS,
				'withOutside' => self::ANSWERS,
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
			'Latte/Bridge/Callers/MethodCallIndex.php' => array_fill_keys(['files', 'values'], self::INPUT_ONLY),
			'Latte/Bridge/Callers/PossibleCallers.php' => ['bodies' => self::INPUT_ONLY],
			'Latte/Bridge/Callers/ReceiverTypes.php' => [
				'files' => 'scope-typed receivers, kept only with no question cut beneath them (ResolvedAppendStore\'s rule)',
			],
			'Latte/Bridge/LifecycleSiteFacts.php' => array_fill_keys(
				['layouts', 'setFiles', 'mutations', 'views', 'entries', 'formulaViews', 'unsentSetups'],
				self::PER_TRACE,
			),
			'Latte/Bridge/PhpFactsCache.php' => array_fill_keys(
				['inProcessCache', 'probedThisRun'],
				'facts envelopes, not kept with a question cut beneath them (PhpFactsCache)',
			),
			'Latte/Bridge/TemplateProperties/AttachmentFlow.php' => array_fill_keys(
				['pinned', 'renders'],
				self::INPUT_ONLY,
			),
			'Latte/Bridge/TemplateProperties/FileUses.php' => array_fill_keys(
				[
					'named',
					'typeNames',
					'creations',
					'returnTypes',
					'uses',
					'templateWrites',
					'templatesHandedOn',
					'parameterWrites',
					'parametersPassed',
					'imports',
					'properties',
					'methodReturns',
					'writeTargets',
					'attachedTo',
					'renders',
					'passesItself',
					'classFilters',
				],
				self::INPUT_ONLY,
			),
			'Latte/Bridge/TemplateProperties/FileUsesStore.php' => ['files' => self::INPUT_ONLY],
			'Latte/Bridge/TemplateProperties/TemplatePropertyJudge.php' => [
				'files' => self::INPUT_ONLY,
				'attachments' => 'the build\'s attachment verdicts over its files, dropped when the build ends',
				'subclasses' => 'the build\'s concrete subclasses of a template class over its files, dropped when the build ends',
				'mentioning' => self::INPUT_ONLY,
				'using' => 'the build\'s files naming a class without declaring a subclass of it, dropped when the build ends',
			],
			'Latte/Bridge/Tracing/AssignedValueTyper.php' => array_fill_keys(
				['resolving', 'provisional', 'assumed', 'locals', 'declared'],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/LatteTraceHooks.php' => array_fill_keys(
				['readSet', 'valueDependencies', 'memo', 'opaque', 'handsOver', 'anywhereSites', 'renderSites', 'bodies', 'sites', 'replacements'],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/RenderContextTracer.php' => array_fill_keys(
				[
					'callerFiles',
					'uncalledRenders',
					'renderTargetOpeners',
					'openedFiles',
					'renderTargets',
					'located',
					'bindings',
					'endContexts',
					'bodies',
					'lifecycleStates',
					'lifecycleSites',
				],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/ScopeValueTyper.php' => array_fill_keys(
				['bodies', 'contextual', 'places', 'readBack', 'parsed'],
				'scope passes kept by the open questions\' rules (consulted questions, cuts, taint); the places of the bodies'
					. ' of a file and a type string read back are input-only',
			),
			'Latte/Bridge/Tracing/TemplateEffects.php' => array_fill_keys(
				[
					'engineValues',
					'origins',
					'creators',
					'held',
					'unattributed',
					'parameters',
					'unattributedEntries',
					'located',
					'freshCreations',
					'bindings',
					'namedCalls',
				],
				self::PER_TRACE,
			),
			'Latte/Bridge/Tracing/TemplatePathResolver.php' => ['readSet' => self::PER_TRACE],
			'Latte/Bridge/Tracing/TemplateRecognizer.php' => array_fill_keys(
				['propertySurfaces', 'returnSurfaces'],
				self::INPUT_ONLY,
			),
			'Latte/Bridge/ValueDependencyLog.php' => array_fill_keys(['frames', 'current'], self::READ_LOG),
			'LatteForms/FormMacroCollector.php' => ['factsByPath' => self::INPUT_ONLY],
			'LatteForms/FormMacroTypeResolver.php' => ['resolving' => self::IN_PROGRESS],
			'LatteForms/OpenForms.php' => [
				'memo' => 'facts and edges of the templates only, kept with no include cycle cut beneath them',
				'reads' => self::READ_LOG,
				'reading' => self::READ_LOG,
				'origins' => 'input-only: the blocks of the templates',
			],
			'LatteForms/OpenedForm.php' => ['proofs' => self::INPUT_ONLY],
			'LatteForms/OpenedForms.php' => array_fill_keys(
				['forms', 'unknown'],
				'the value being built, no memo',
			),
			'LatteForms/ReferenceJudge.php' => [
				'values' => 'collected data of the run, set on a copy for one judgement at the end of the run, no memo',
			],
			'LatteForms/TagChecks.php' => array_fill_keys(['tags', 'labels'], self::INPUT_ONLY),
			'NetteTracing/ComponentTree/ComponentAdds.php' => array_fill_keys(
				['adds', 'creators', 'standIns'],
				self::PER_TRACE,
			),
			'NetteTracing/ComponentTree/ComponentTreeModel.php' => array_fill_keys(
				['itemWrites', 'definitions', 'stores', 'changed', 'typedFiles'],
				self::PER_TRACE,
			),
			'NetteTracing/ComponentTree/ComponentTreeTraceHooks.php' => array_fill_keys(
				['constructions', 'generated', 'keptProperties', 'handing'],
				self::PER_TRACE,
			),
			'NetteTracing/ComponentTree/EnumCases.php' => ['readFiles' => self::PER_TRACE],
			'NetteTracing/ComponentTree/MultiplierFactories.php' => array_fill_keys(
				['given', 'classes', 'readFiles'],
				self::PER_TRACE,
			),
			'NetteTracing/ComponentTree/WrittenLocals.php' => [
				'names' => 'input-only: the variables a body writes, an attribute of the body',
			],
			'NetteTracing/HierarchyOverrides.php' => array_fill_keys(
				['valueDependencies', 'tips', 'packageOverrides'],
				self::PER_TRACE,
			),
			'NetteTracing/NetteModel.php' => array_fill_keys(
				['earlyTerminating', 'earlyTerminatingByMethod'],
				self::INPUT_ONLY,
			),
			'NetteTracing/SmartObjectEvents.php' => array_fill_keys(
				['handlers', 'appendingBodies', 'files', 'complete', 'values'],
				self::PER_TRACE,
			),
			'NetteTracing/SubclassUniverse.php' => ['withHelpers' => self::INPUT_ONLY],
		];
	}

}
