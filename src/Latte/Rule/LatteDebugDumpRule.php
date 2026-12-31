<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingOpaque;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Cache\LatteRenderFactsValueExtension;
use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Declarations\HandedTypeDescriptions;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function array_map;
use function array_merge;
use function count;
use function implode;
use function is_string;
use function ltrim;
use function sort;
use function sprintf;
use function strncmp;
use function strtolower;
use const SORT_STRING;

/**
 * @implements Rule<FuncCall>
 */
final class LatteDebugDumpRule implements Rule
{

	public const IDENTIFIER = 'orisai.nette.latte.debugDump';

	private const MAIN_METHOD = 'latteMain';

	private const FN_INCLUDERS_FQN = 'oriphpstan\nette\latte\testing\dumplatteincluders';

	private const FN_INCLUDERS_SHORT = 'dumplatteincluders';

	private const FN_VAR_ORIGIN_FQN = 'oriphpstan\nette\latte\testing\dumplattevarorigin';

	private const FN_VAR_ORIGIN_SHORT = 'dumplattevarorigin';

	private const FN_CUSTOMS_FQN = 'oriphpstan\nette\latte\testing\dumplattecustoms';

	private const FN_CUSTOMS_SHORT = 'dumplattecustoms';

	private const FN_RENDER_FACTS_FQN = 'oriphpstan\nette\latte\testing\dumplatterenderfacts';

	private const FN_RENDER_FACTS_SHORT = 'dumplatterenderfacts';

	private const FN_PAIRING_FQN = 'oriphpstan\nette\latte\testing\dumplattepairing';

	private const FN_PAIRING_SHORT = 'dumplattepairing';

	private const FN_DISCOVERY_FQN = 'oriphpstan\nette\latte\testing\dumplattediscovery';

	private const FN_DISCOVERY_SHORT = 'dumplattediscovery';

	private ContextResolver $contextResolver;

	private TemplateEdgeIndex $edgeIndex;

	private LatteUniverse $universe;

	private ?CustomsHarvester $harvester;

	private ?TemplateTypeCustoms $templateTypeCustoms;

	private ?RenderFactsAssembler $renderWalk;

	private ?PhpFactsCache $renderFactsCache;

	private ?PairingJudge $pairingJudge;

	private ?ReflectionProvider $reflectionProvider;

	public function __construct(
		ConfigurationGuard $guard,
		ContextResolver $contextResolver,
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		?CustomsHarvester $harvester = null,
		?TemplateTypeCustoms $templateTypeCustoms = null,
		?RenderFactsAssembler $renderWalk = null,
		?PhpFactsCache $renderFactsCache = null,
		?PairingJudge $pairingJudge = null,
		?ReflectionProvider $reflectionProvider = null
	)
	{
		$guard->validate();
		$this->contextResolver = $contextResolver;
		$this->edgeIndex = $edgeIndex;
		$this->universe = $universe;
		$this->harvester = $harvester;
		$this->templateTypeCustoms = $templateTypeCustoms;
		$this->renderWalk = $renderWalk;
		$this->renderFactsCache = $renderFactsCache;
		$this->pairingJudge = $pairingJudge;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return FuncCall::class;
	}

	/**
	 * @param FuncCall $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$node->name instanceof Name || $node->isPartialFunctionApplication()) {
			return [];
		}

		$funcName = strtolower(ltrim($node->name->toString(), '\\'));

		// Render facts, pairing and discovery describe a PHP class, so they are dumped from any analysed file.
		if ($funcName === self::FN_RENDER_FACTS_FQN || $funcName === self::FN_RENDER_FACTS_SHORT) {
			return [$this->dumpRenderFacts($node, $scope)];
		}

		if ($funcName === self::FN_PAIRING_FQN || $funcName === self::FN_PAIRING_SHORT) {
			return [$this->dumpPairing($node, $scope)];
		}

		if ($funcName === self::FN_DISCOVERY_FQN || $funcName === self::FN_DISCOVERY_SHORT) {
			return [$this->dumpDiscovery($node, $scope)];
		}

		if (!TemplatePath::is($scope->getFile())) {
			return [];
		}

		if ($funcName === self::FN_INCLUDERS_FQN || $funcName === self::FN_INCLUDERS_SHORT) {
			return [$this->dumpIncluders($node, $scope)];
		}

		if (
			($funcName === self::FN_VAR_ORIGIN_FQN || $funcName === self::FN_VAR_ORIGIN_SHORT)
			&& count($node->getArgs()) >= 1
		) {
			return [$this->dumpVarOrigin($node, $scope)];
		}

		if ($funcName === self::FN_CUSTOMS_FQN || $funcName === self::FN_CUSTOMS_SHORT) {
			return [$this->dumpCustoms($node, $scope)];
		}

		return [];
	}

	private function dumpIncluders(FuncCall $node, Scope $scope): IdentifierRuleError
	{
		$file = $this->universe->relativePath($scope->getFile());
		$edges = $this->edgeIndex->incomingEdges($file);

		if ($edges === []) {
			return $this->error(
				'no incoming Latte edges (convention-wired? PHP-side wiring is invisible until phase 3)',
				$node,
			);
		}

		$lines = [];
		foreach ($edges as $edge) {
			$includerRel = $edge['includer'];
			$site = $edge['site'];
			$lines[] = sprintf('%s:%d (%s)', $includerRel, $site->getLatteLine(), $site->getTag());
		}

		return $this->error(implode("\n", $lines), $node);
	}

	private function dumpVarOrigin(FuncCall $node, Scope $scope): IdentifierRuleError
	{
		$argExpr = $node->getArgs()[0]->value;
		$name = $argExpr instanceof Variable && is_string($argExpr->name) ? $argExpr->name : null;
		$effectiveType = $scope->getType($argExpr)->describe(VerbosityLevel::precise());

		$file = $this->universe->relativePath($scope->getFile());
		$context = $this->contextFor($file, $scope->getFunctionName());

		$exprLabel = $name !== null ? '$' . $name : 'expr';
		$provenanceText = $name !== null && $context !== null
			? ($context->getProvenance()[$name] ?? 'default:mixed')
			: 'unknown';

		$message = sprintf(
			"%s: %s\nincluders: %s\nprovenance: %s\ncontext: %s",
			$exprLabel,
			$effectiveType,
			$this->describeIncluders($context),
			$provenanceText,
			$name !== null ? $this->describeContextType($context, $name) : $effectiveType,
		);

		return $this->error($message, $node);
	}

	private function dumpCustoms(FuncCall $node, Scope $scope): IdentifierRuleError
	{
		$harvested = $this->harvester !== null ? $this->harvester->harvest() : HarvestedCustoms::empty();

		$lines = [];
		if ($this->harvester !== null && $this->harvester->hasConfiguredSource()) {
			$lines[] = 'global filters: ' . $this->describeHarvestEntries(
				$harvested->getFilters(),
				$harvested->getFilterOriginalNames(),
			);
			if ($harvested->getFilterLoaders() !== null) {
				$lines[] = 'loader filters: ' . $this->describeNames(array_keys($harvested->getLoaderFilters()));
			}

			if ($harvested->getUnaskedFilterLoaders() !== null) {
				$lines[] = 'loader filters: not asked, as ' . $harvested->getUnaskedFilterLoaders();
			}

			$lines[] = 'global functions: ' . $this->describeHarvestEntries(
				$harvested->getFunctions(),
				$harvested->getFunctionOriginalNames(),
			);
			$lines[] = 'global macros: ' . $this->describeNames($harvested->getMacroNames());
			foreach ($harvested->getSourceNotes() as $note) {
				$lines[] = 'harvest note: ' . $note;
			}

			foreach ($harvested->getSourceProblems() as $problem) {
				$lines[] = 'harvest problem: ' . $problem;
			}
		} else {
			$lines[] = 'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)';
		}

		$templateTypeClass = $this->templateTypeClassFor($scope->getFile());
		$filtersFor = $this->templateTypeCustoms !== null
			? $this->templateTypeCustoms->filtersFor($templateTypeClass)
			: [];
		$functionsFor = $this->templateTypeCustoms !== null
			? $this->templateTypeCustoms->functionsFor($templateTypeClass)
			: [];

		$lines[] = 'template: ' . ($templateTypeClass ?? '(none)');
		$lines[] = 'template filters: ' . $this->describeTemplateEntries($filtersFor);
		$lines[] = 'template functions: ' . $this->describeTemplateEntries($functionsFor);

		return $this->error(implode("\n", $lines), $node);
	}

	private function dumpRenderFacts(FuncCall $node, DependencyTracker $scope): IdentifierRuleError
	{
		$className = $this->classConstantArgument($node);
		if ($className === null) {
			return $this->error('dumpLatteRenderFacts() expects a ::class constant argument', $node);
		}

		$walk = $this->renderWalk;
		if ($walk === null) {
			return $this->error("class: {$className}\nno render facts: RenderFactsAssembler not wired", $node);
		}

		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, SentText::encode($className));
		$facts = $this->renderFactsCache !== null
			? $this->renderFactsCache->remember(
				$className,
				static fn (): PhpRenderFacts => $walk->factsFor($className),
			)
			: $walk->factsFor($className);

		if (!Qualification::qualifies($facts)) {
			return $this->error(
				"class: {$className}\nno render facts: " . $this->describeFactlessClass($className, $facts),
				$node,
			);
		}

		$templateClass = $facts->getTemplateClass();

		$lines = ['class: ' . $className];
		$lines[] = sprintf(
			'template class: %s (%s, %s)',
			$templateClass->getClassName(),
			$templateClass->getChannel(),
			$templateClass->getCertainty(),
		);

		if ($facts->getTemplateClassCandidates() !== []) {
			$lines[] = 'template class candidates:';
			foreach ($facts->getTemplateClassCandidates() as $candidate) {
				$sites = $candidate->getSites();
				$lines[] = sprintf(
					'%s (%s, %s)%s',
					$candidate->getClassName(),
					$candidate->getChannel(),
					$candidate->getCertainty(),
					$sites === [] ? '' : ' @ ' . implode(', ', $sites),
				);
			}
		}

		if ($facts->getAssignments() === []) {
			$lines[] = 'assignments: (none)';
		} else {
			$lines[] = 'assignments:';
			foreach ($facts->getAssignments() as $var => $assignment) {
				$lines[] = sprintf(
					'$%s: %s (%s) @ %s',
					$var,
					HandedTypeDescriptions::readable($assignment->getTypeString()),
					$assignment->getCertainty(),
					$this->describeSites($assignment->getSites()),
				);
			}
		}

		if ($facts->getSetFileTargets() === []) {
			$lines[] = 'setFile targets: (none)';
		} else {
			$lines[] = 'setFile targets:';
			foreach ($facts->getSetFileTargets() as $target) {
				$path = $target->getPath();
				$lines[] = sprintf(
					'%s (%s) @ %s',
					$path === null
						? $target->getKind()
						: $target->getKind() . " '" . $this->universe->relativePath($path) . "'",
					$target->getCertainty(),
					$this->describeSites([$target->getSite()]),
				);
			}
		}

		if ($facts->getRenderSites() === []) {
			$lines[] = 'render sites: (none)';
		} else {
			$lines[] = 'render sites:';
			foreach ($facts->getRenderSites() as $renderSite) {
				$site = $this->describeSites([$renderSite->getSite()]);
				$literalPath = $renderSite->getLiteralPath();
				if (!$renderSite->hasFileArg()) {
					$lines[] = $site . ' (no file arg)';
				} elseif ($literalPath === null) {
					$lines[] = $site . ' (file arg, non-literal)';
				} else {
					$lines[] = $site . " (file: '" . $this->universe->relativePath($literalPath) . "')";
				}
			}
		}

		$lines = array_merge(
			$lines,
			$this->describeCallables('filters', $facts->getFilters(), $facts->getOpenFilterSites()),
			$this->describeCallables('functions', $facts->getFunctions(), $facts->getOpenFunctionSites()),
			self::describeRenderContexts($facts),
		);

		return $this->error(implode("\n", $lines), $node);
	}

	/**
	 * @return list<string>
	 */
	private static function describeRenderContexts(PhpRenderFacts $facts): array
	{
		$contexts = $facts->getRenderContexts();
		$openers = $facts->getRenderTargetOpeners();
		if ($contexts === [] && $openers === []) {
			return [];
		}

		$lines = ['render contexts:' . ($openers === [] ? '' : ' (targets opened by ' . implode(', ', $openers) . ')')];
		foreach ($contexts as $context) {
			$file = $context->getFile();
			$lines[] = sprintf(
				'%s -> %s',
				$context->getLabel(),
				$file !== null
					? "'" . $file . "'"
					: ($context->isConventional() ? 'view ' . ($context->getView() ?? '*') : 'file unknown'),
			);
			foreach (['filter' => 'filters', 'function' => 'functions'] as $type => $heading) {
				$names = [];
				foreach ($context->getRegistrations($type) as $name => $registration) {
					$names[] = $name . ($registration['always'] ? '' : ' (maybe: ' . ($registration['reason'] ?? '') . ')');
				}

				foreach ($context->getLate($type) as $name) {
					$names[] = $name . ' (only after the render)';
				}

				if ($names !== []) {
					$lines[] = '  ' . $heading . ': ' . implode(', ', $names);
				}
			}

			$variables = [];
			foreach ($context->getVariables() as $name => $assignment) {
				$variables[] = '$' . $name . ': ' . HandedTypeDescriptions::readable($assignment['type'])
					. ($assignment['always'] ? '' : ' (maybe: ' . ($assignment['reason'] ?? '') . ')');
			}

			foreach ($context->getLateVariables() as $name) {
				$variables[] = '$' . $name . ' (only after the render)';
			}

			if ($variables !== []) {
				$lines[] = '  variables: ' . implode(', ', $variables);
			}

			$openings = [];
			foreach ($context->getOpenings() as $opening) {
				$openings[] = $opening['type'] . ' ' . $opening['reason'] . ' in ' . $opening['method'];
			}

			if ($openings !== []) {
				$lines[] = '  open: ' . implode(', ', $openings);
			}
		}

		return $lines;
	}

	/**
	 * @param array<string, CallableFact> $callables
	 * @param list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}> $openSites
	 * @return list<string>
	 */
	private function describeCallables(string $heading, array $callables, array $openSites): array
	{
		if ($callables === [] && $openSites === []) {
			return [];
		}

		$open = [];
		foreach ($openSites as $site) {
			$open[] = $site['reason'] . ' @ ' . $this->describeSites(
				[['file' => $site['file'], 'line' => $site['line']]],
			);
		}

		$lines = [$heading . ':' . ($open === [] ? '' : ' (open: ' . implode(', ', $open) . ')')];
		foreach ($callables as $callable) {
			$lines[] = sprintf(
				'%s: %s (%s) @ %s',
				$callable->getName(),
				$callable->getKind() === CallableFact::KIND_STUB || $callable->getTarget() === ''
					? $callable->getKind()
					: $callable->getKind() . ' ' . $callable->getTarget(),
				$callable->getCertainty(),
				$this->describeSites($callable->getSites()),
			);
		}

		return $lines;
	}

	private function dumpPairing(FuncCall $node, DependencyTracker $scope): IdentifierRuleError
	{
		$className = $this->classConstantArgument($node);
		if ($className === null) {
			return $this->error('dumpLattePairing() expects a ::class constant argument', $node);
		}

		$walk = $this->renderWalk;
		if ($walk === null) {
			return $this->error("class: {$className}\nno pairing: RenderFactsAssembler not wired", $node);
		}

		if ($this->pairingJudge === null) {
			return $this->error("class: {$className}\nno pairing: PairingJudge not wired", $node);
		}

		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, SentText::encode($className));
		$facts = $this->renderFactsCache !== null
			? $this->renderFactsCache->remember(
				$className,
				static fn (): PhpRenderFacts => $walk->factsFor($className),
			)
			: $walk->factsFor($className);

		// judge() throws on non-qualifying facts.
		if (!Qualification::qualifies($facts)) {
			return $this->error(
				"class: {$className}\nno pairing: " . $this->describeFactlessClass($className, $facts),
				$node,
			);
		}

		$verdict = $this->pairingJudge->judge($facts);

		$lines = ['class: ' . $className];
		$lines[] = sprintf(
			'primary: %s (%s, %s)',
			$verdict->getPrimaryClass(),
			$verdict->getPrimaryChannel(),
			$verdict->getPrimaryCertainty(),
		);

		if ($verdict->getCandidates() === []) {
			$lines[] = 'candidates: (none)';
		} else {
			$lines[] = 'candidates:';
			foreach ($verdict->getCandidates() as $candidate) {
				$sites = $candidate->getSites();
				$lines[] = sprintf(
					'%s (%s, %s)%s',
					$candidate->getClassName(),
					$candidate->getChannel(),
					$candidate->getCertainty(),
					$sites === [] ? '' : ' @ ' . implode(', ', $sites),
				);
			}
		}

		if ($verdict->getSitePairings() === []) {
			$lines[] = 'site pairings: (none)';
		} else {
			$lines[] = 'site pairings:';
			foreach ($verdict->getSitePairings() as $sitePairing) {
				$lines[] = sprintf(
					'%s (%s) @ %d',
					$sitePairing->getClassName(),
					$sitePairing->getChannel(),
					$sitePairing->getLine(),
				);
			}
		}

		$mergedConflicts = LattePairingRule::mergeConflicts($verdict->getConflicts());
		if ($mergedConflicts === []) {
			$lines[] = 'conflicts: (none)';
		} else {
			$lines[] = 'conflicts:';
			foreach ($mergedConflicts as $conflict) {
				$lines[] = sprintf(
					'%s (%s) vs %s (%s)',
					$conflict['declaredClass'],
					implode(', ', $conflict['declaredChannels']),
					$conflict['runtimeClass'],
					implode(', ', $conflict['runtimeChannels']),
				);
			}
		}

		if ($verdict->getOpaques() === []) {
			$lines[] = 'opaques: (none)';
		} else {
			$lines[] = 'opaques:';
			foreach ($verdict->getOpaques() as $opaque) {
				$lines[] = $opaque->getLine() === PairingOpaque::NO_SITE_LINE
					? $opaque->getChannel()
					: $opaque->getChannel() . ' @ ' . $opaque->getLine();
			}
		}

		return $this->error(implode("\n", $lines), $node);
	}

	private function dumpDiscovery(FuncCall $node, DependencyTracker $scope): IdentifierRuleError
	{
		$className = $this->classConstantArgument($node);
		if ($className === null) {
			return $this->error('dumpLatteDiscovery() expects a ::class constant argument', $node);
		}

		$walk = $this->renderWalk;
		if ($walk === null) {
			return $this->error("class: {$className}\nno discovery: RenderFactsAssembler not wired", $node);
		}

		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, SentText::encode($className));
		$facts = $this->renderFactsCache !== null
			? $this->renderFactsCache->remember(
				$className,
				static fn (): PhpRenderFacts => $walk->factsFor($className),
			)
			: $walk->factsFor($className);

		if (!Qualification::qualifies($facts)) {
			return $this->error(
				"class: {$className}\nno discovery: " . $this->describeFactlessClass($className, $facts),
				$node,
			);
		}

		$discovery = $facts->getDiscovery();
		// Hand-built or restored facts may carry none, which must not read as "discovery found nothing".
		if ($discovery === null) {
			return $this->error("class: {$className}\nno discovery: facts carry no discovery fact", $node);
		}

		$lines = ['class: ' . $className];
		$lines[] = 'open view set: ' . ($facts->hasOpenViewSet() ? 'yes' : 'no');

		if ($facts->getViews() === []) {
			$lines[] = 'views: (none)';
		} else {
			$lines[] = 'views:';
			foreach ($facts->getViews() as $view) {
				$lines[] = sprintf(
					'%s (%s) @ %s from %s',
					$view->getName(),
					$view->getCertainty(),
					$this->describeSites($view->getSites()),
					self::describeViewSources($view->getSources()),
				);
			}
		}

		if ($discovery->getViewCandidates() === []) {
			$lines[] = 'view candidates: (none)';
		} else {
			$lines[] = 'view candidates:';
			foreach ($discovery->getViewCandidates() as $view => $candidates) {
				$label = (string) $view === '' ? '(no view)' : (string) $view;
				$lines[] = $candidates === [] ? $label . ': (none)' : $label . ':';
				foreach ($candidates as $candidate) {
					$lines[] = self::describeCandidate($candidate);
				}
			}
		}

		if ($discovery->getLayoutCandidates() === []) {
			$lines[] = 'layout candidates: (none)';
		} else {
			$lines[] = 'layout candidates:';
			foreach ($discovery->getLayoutCandidates() as $candidate) {
				$lines[] = self::describeCandidate($candidate);
			}
		}

		if ($discovery->getOpaques() === []) {
			$lines[] = 'opaques: (none)';
		} else {
			$lines[] = 'opaques:';
			foreach ($discovery->getOpaques() as $opaque) {
				$line = $opaque['line'];
				$lines[] = $line === null ? $opaque['reason'] : $opaque['reason'] . ' @ ' . $line;
			}
		}

		if ($discovery->getOpenRenders() !== []) {
			$lines[] = 'open renders:';
			foreach ($discovery->getOpenRenders() as $render) {
				$lines[] = $render['by'] . ($render['variables'] === []
					? ''
					: ' (' . implode(', ', $render['variables']) . ')');
			}
		}

		$ineffective = [];
		foreach ($facts->getMutations() as $mutation) {
			if ($mutation->getEffectiveness() !== MutationFact::EFFECTIVE_NO) {
				continue;
			}

			$ineffective[] = sprintf(
				'%s (%s) @ %d',
				$mutation->getKind(),
				$mutation->getPhase(),
				$mutation->getLine(),
			);
		}

		if ($ineffective === []) {
			$lines[] = 'ineffective mutations: (none)';
		} else {
			$lines[] = 'ineffective mutations:';
			foreach ($ineffective as $entry) {
				$lines[] = $entry;
			}
		}

		return $this->error(implode("\n", $lines), $node);
	}

	/**
	 * @param list<MutationFact|string> $sources
	 */
	private static function describeViewSources(array $sources): string
	{
		$parts = [];
		foreach ($sources as $source) {
			$parts[] = is_string($source) ? $source : $source->getKind() . ':' . $source->getLine();
		}

		return implode(', ', $parts);
	}

	private static function describeCandidate(CandidatePath $candidate): string
	{
		return sprintf(
			'%s (%s, %s%s)',
			$candidate->getPath(),
			$candidate->getKind(),
			$candidate->exists() ? 'exists' : 'missing',
			$candidate->isChosen() ? ', chosen' : '',
		);
	}

	/** Why a class has no facts to dump; without a reflection provider an unknown and a file-less class read alike. */
	private function describeFactlessClass(string $className, PhpRenderFacts $facts): string
	{
		$nonQualifying = 'class does not qualify'
			. ' (no template surface or trusted createTemplate call under the app root)';

		if ($this->reflectionProvider === null) {
			return $facts->getReadSet() === [] ? 'class not found' : $nonQualifying;
		}

		if (!$this->reflectionProvider->hasClass($className)) {
			return 'class not found';
		}

		if ($this->reflectionProvider->getClass($className)->getFileName() === null) {
			return 'class has no analyzable file';
		}

		return $nonQualifying;
	}

	private function classConstantArgument(FuncCall $node): ?string
	{
		$args = $node->getArgs();
		if ($args === []) {
			return null;
		}

		$expr = $args[0]->value;
		if (
			!$expr instanceof ClassConstFetch
			|| !$expr->class instanceof Name
			|| !$expr->name instanceof Identifier
			|| strtolower($expr->name->toString()) !== 'class'
		) {
			return null;
		}

		return ltrim($expr->class->toString(), '\\');
	}

	/**
	 * @param list<array{file: string, line: int}> $sites
	 */
	private function describeSites(array $sites): string
	{
		return implode(', ', array_map(
			fn (array $site): string => $this->universe->relativePath($site['file']) . ':' . $site['line'],
			$sites,
		));
	}

	private function templateTypeClassFor(string $file): ?string
	{
		return $this->edgeIndex->declarationsFor($file)->getTemplateTypeClass();
	}

	/**
	 * @param array<string, callable(mixed...): mixed> $entries
	 * @param array<string, string> $originalNames
	 */
	private function describeHarvestEntries(array $entries, array $originalNames): string
	{
		if ($entries === []) {
			return '(none)';
		}

		$names = array_keys($entries);
		sort($names, SORT_STRING);

		$parts = [];
		foreach ($names as $name) {
			$orig = $originalNames[strtolower($name)] ?? null;
			$parts[] = $orig !== null && $orig !== $name ? sprintf('%s (%s)', $name, $orig) : $name;
		}

		return implode(', ', $parts);
	}

	/**
	 * @param list<string> $names
	 */
	private function describeNames(array $names): string
	{
		if ($names === []) {
			return '(none)';
		}

		$sorted = $names;
		sort($sorted, SORT_STRING);

		return implode(', ', $sorted);
	}

	/**
	 * @param array<string, array{string, string, bool, bool}> $entries
	 */
	private function describeTemplateEntries(array $entries): string
	{
		if ($entries === []) {
			return '(none)';
		}

		$parts = [];
		foreach ($entries as $entry) {
			[$declaringClass, $name] = $entry;
			$parts[] = sprintf('%s (%s)', $name, $declaringClass);
		}

		sort($parts, SORT_STRING);

		return implode(', ', $parts);
	}

	private function contextFor(string $file, ?string $function): ?TemplateContext
	{
		if ($function === self::MAIN_METHOD) {
			return $this->contextResolver->contextFor($file);
		}

		foreach ($this->contextResolver->blockContextsFor($file) as $blockName => $context) {
			if (BlockMethodName::of($blockName) === $function) {
				return $context;
			}
		}

		return $function !== null && strncmp($function, 'block', 5) === 0
			? $this->contextResolver->contextFor($file)
			: null;
	}

	private function describeIncluders(?TemplateContext $context): string
	{
		if ($context === null) {
			return 'unknown';
		}

		$chain = $context->getChain();

		return $chain === [] ? 'root (no incoming edges)' : implode(', ', $chain);
	}

	private function describeContextType(?TemplateContext $context, string $name): string
	{
		if ($context === null || !isset($context->getVars()[$name])) {
			return 'mixed';
		}

		return HandedTypeDescriptions::readable($context->getVars()[$name])
			. (isset($context->getMaybe()[$name]) ? ' (possibly undefined)' : '');
	}

	private function error(string $message, FuncCall $node): IdentifierRuleError
	{
		return RuleErrorBuilder::message($message)
			->nonIgnorable()
			->identifier(self::IDENTIFIER)
			->line($node->getStartLine())
			->build();
	}

}
