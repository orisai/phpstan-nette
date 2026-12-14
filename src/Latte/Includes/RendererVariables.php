<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateParameterJoin;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use PHPStan\DependencyInjection\Container;
use PHPStan\PhpDoc\TypeStringResolver;
use function array_diff_key;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function in_array;
use function ksort;
use function reset;
use function serialize;
use function sha1;
use function sprintf;
use function usort;
use const SORT_STRING;

// The template variables PHP code assigns before rendering a template ($template->x = …, setParameters(), add(),
// render($file, [...])), read off the renders of every renderer reaching the template - its own discovery records and
// those of every template whose engine renders it through an include, embed, import or layout: a
// variable every render assigns is defined with the union of the assigned types, one some renders assign only (on
// some paths, conditionally, in a signal handler, by another renderer of a shared template) is possibly undefined
// with a witness naming a render lacking it, one assigned only after the render is undefined with the render named,
// and a render assigning variables it does not name (a dynamic name, an array the trace cannot read) makes every
// other variable possibly undefined. A renderer whose template class is not Nette's DefaultTemplate (nor the bare
// Template floor) declares its variables in that class: it is the interface, and the trace stops there.
/**
 * @phpstan-type Resolved array{vars: array<string, string>, maybe: array<string, string>, late: array<string, string>, open: string|null}
 * @phpstan-type CallerCheck array{site: string, caller: string, method: string, vars: array<string, string|null>}
 */
final class RendererVariables
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	public const PAIRING_JUDGE_SERVICE_NAME = 'lattePairingJudge';

	private const RESERVED = ['this'];

	private Container $container;

	private ?TypeDescriptionUnion $typeUnion = null;

	private DiscoveryStore $store;

	private TemplateEdgeIndex $index;

	private bool $includeIsolation;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private ?PairingJudge $judge = null;

	private FactoryProvidedVars $factoryProvidedVars;

	/** @var array<string, Resolved> */
	private array $memo = [];

	/** @var array<string, list<CallerCheck>> */
	private array $callerMemo = [];

	public function __construct(
		Container $container,
		DiscoveryStore $store,
		TemplateEdgeIndex $index,
		bool $includeIsolation,
		bool $enabled,
		FactoryProvidedVars $factoryProvidedVars
	)
	{
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->container = $container;
		$this->store = $store;
		$this->index = $index;
		$this->includeIsolation = $includeIsolation;
		$this->enabled = $enabled;
	}

	/**
	 * @return Resolved
	 */
	public function resolveFor(string $projectRelativePath): array
	{
		if (array_key_exists($projectRelativePath, $this->memo)) {
			return $this->memo[$projectRelativePath];
		}

		return $this->memo[$projectRelativePath] = $this->resolve($projectRelativePath);
	}

	/**
	 * The renders passing the template to a method rendering what its callers pass that is still a way to it of its
	 * own, each with what it assigns: name => null where it always does, else the reason it may not.
	 *
	 * @return list<CallerCheck>
	 */
	public function callerChecksFor(string $projectRelativePath): array
	{
		$this->resolveFor($projectRelativePath);

		return $this->callerMemo[$projectRelativePath] ?? [];
	}

	/**
	 * @return Resolved
	 */
	private function resolve(string $projectRelativePath): array
	{
		$resolved = ['vars' => [], 'maybe' => [], 'late' => [], 'open' => null];
		if (!$this->enabled) {
			return $resolved;
		}

		/** @var array<string, array{string, RenderContextFact}> $selected */
		$selected = [];
		/** @var array<string, array{string, RenderContextFact}> $unrendered */
		$unrendered = [];
		$traced = false;
		$declares = false;
		$byPattern = [];
		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while ($queue !== []) {
			$template = array_pop($queue);
			$records = $this->store->recordsForTemplate($template);
			foreach ($this->index->incomingEdges($template) as $edge) {
				$site = $edge['site'];
				if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
					continue;
				}

				$includer = $edge['includer'];
				if (!EdgeScope::inheritsScope($site, $this->includeIsolation)) {
					$context = self::lackingContext(sprintf('the {%s} in %s', $site->getTag(), $includer));
					$selected["\x01" . $context->getLabel()] = ['', $context];

					continue;
				}

				if (!isset($visited[$includer])) {
					$visited[$includer] = true;
					$queue[] = $includer;
				}
			}

			foreach ($records as $record) {
				$className = $record['class'];
				$facts = $this->recordSource()->factsFor($className);
				if (
					!Qualification::qualifies($facts)
					|| RenderContextSelection::rendersNoView($facts, $record['kind'], $record['view'], $template)
				) {
					continue;
				}

				$contexts = $this->tracesVariables($facts)
					? self::contextsReaching($className, $facts, $record['kind'], $record['view'], $template)
					: $this->engineContextsReaching($className, $facts, $record['kind'], $record['view'], $template);

				// A template above that no path of its renderer renders is a way down to this one only when no
				// known one is.
				// A presenter renders only on its lifecycle paths, so one no path of which renders this template counts
				// like a template above that none renders.
				$elsewhere = ($template !== $projectRelativePath || $facts->isLifecycleTraced())
					&& RenderContextSelection::isUnrendered($facts, $record['kind'], $record['view'], $template);
				foreach ($contexts as $context) {
					$key = $className . "\0" . $context->getLabel() . "\0" . sha1(serialize($context->toArray()));
					if ($elsewhere) {
						$unrendered[$key] = [$className, $context];

						continue;
					}

					$interface = $context->getLabel() === self::interfaceLabel($className);
					$traced = $traced || !$interface;
					$declares = $declares
						|| ($interface && ($context->getVariables() !== [] || $context->getOpenings() !== []));
					$selected[$key] = [$className, $context];
					if (RenderContextSelection::reachesOnlyByPattern($context, $template)) {
						$byPattern[$key] = $context->getLabel();
					}
				}
			}
		}

		$this->callerMemo[$projectRelativePath] = self::callerChecks(TemplateParameterJoin::genericCallers($selected));
		$selected = TemplateParameterJoin::joined($selected);
		$unrendered = TemplateParameterJoin::joined($unrendered);
		if (!$traced && $unrendered !== []) {
			$selected += $unrendered;
			$traced = true;
		}

		if (!$traced && !$declares) {
			return $resolved;
		}

		ksort($selected, SORT_STRING);
		$contexts = [];
		foreach ($selected as $entry) {
			$contexts[] = $entry;
		}

		usort(
			$contexts,
			static fn (array $a, array $b): int => [$a[0], $a[1]->getLabel()] <=> [$b[0], $b[1]->getLabel()],
		);

		$resolved = $this->aggregate($contexts);
		$named = array_diff_key($selected, $byPattern);
		if ($byPattern !== [] && $named === [] && $resolved['open'] === null) {
			ksort($byPattern, SORT_STRING);
			$resolved['open'] = sprintf(
				'only %s, naming no file of its own, reaches this template, so its other renderers are not known',
				reset($byPattern),
			);
		}

		return $resolved;
	}

	// Nette's DefaultTemplate and the bridge's Template it extends take any variable, and the bare Template floor names
	// no class, so what PHP assigns is what the template gets; any other template class declares the template's
	// variables, and nothing is traced through it.
	private function tracesVariables(PhpRenderFacts $facts): bool
	{
		$verdict = $this->judge()->judge($facts);

		return $verdict->getOpaques() !== []
			|| $verdict->getPrimaryChannel() === TemplateClassFact::CHANNEL_TEMPLATE_FLOOR
			|| $verdict->getPrimaryClass() === TemplateClassFact::DYNAMIC_CLASS_NAME
			|| in_array($verdict->getPrimaryClass(), [DefaultTemplate::class, BridgeTemplate::class], true);
	}

	/**
	 * @return list<RenderContextFact>
	 */
	private static function contextsReaching(
		string $className,
		PhpRenderFacts $facts,
		string $kind,
		?string $view,
		string $template
	): array
	{
		$reaching = RenderContextSelection::reaching($facts, $kind, $view, $template);
		if ($reaching !== []) {
			return $reaching;
		}

		$ends = RenderContextSelection::endsReaching($facts, $kind, $view, $template);
		if ($ends !== []) {
			return $ends;
		}

		if (RenderContextSelection::isUnrendered($facts, $kind, $view, $template)) {
			return [self::classContext($className, $facts, RenderContextSelection::unrenderedReason($className))];
		}

		return $facts->getRenderContexts() === []
			? [self::classContext($className, $facts, null)]
			: $facts->getRenderContexts();
	}

	// A renderer whose template class declares its variables: its renders through an engine of its own still pass what
	// they pass, every other way is the interface, which defines every variable the class declares.

	/**
	 * @return list<RenderContextFact>
	 */
	private function engineContextsReaching(
		string $className,
		PhpRenderFacts $facts,
		string $kind,
		?string $view,
		string $template
	): array
	{
		$engine = [];
		$other = false;
		foreach (self::contextsReaching($className, $facts, $kind, $view, $template) as $context) {
			if ($context->isEngine()) {
				$engine[] = $context;
			} else {
				$other = true;
			}
		}

		if ($other || $engine === []) {
			$engine[] = self::interfaceContext($className, $this->factoryProvidedVars->declaredVariablesOf($className));
		}

		return $engine;
	}

	// A renderer without a render the walk sees: its assignments anywhere, a conditional one as maybe - every one when
	// no path of it renders the template.
	private static function classContext(
		string $className,
		PhpRenderFacts $facts,
		?string $unrendered
	): RenderContextFact
	{
		$variables = [];
		foreach ($facts->getAssignments() as $name => $assignment) {
			$always = $unrendered === null && $assignment->getCertainty() === Certainty::HAPPENS;
			$variables[$name] = [
				'always' => $always,
				'type' => $assignment->getTypeString(),
				'reason' => $always ? null : $unrendered ?? 'conditionally',
			];
		}

		return new RenderContextFact($className, null, null, false, [], [], [], [], [], $variables, []);
	}

	// A way to the template no known render takes, or one that hands it none of the includer's variables.
	private static function lackingContext(string $label): RenderContextFact
	{
		return new RenderContextFact($label, null, null, false, [], [], [], [], [], [], []);
	}

	// A renderer whose template class is the interface: the render assigns nothing the trace follows, the class declares
	// what the template has; a class PHP cannot load leaves the variables open.

	/**
	 * @param array{string, array<string, string>|null}|null $declared
	 */
	private static function interfaceContext(string $className, ?array $declared): RenderContextFact
	{
		$variables = [];
		foreach ($declared[1] ?? [] as $name => $type) {
			$variables[$name] = ['always' => true, 'type' => $type, 'reason' => null];
		}

		$openings = $declared !== null && $declared[1] === null
			? [['type' => 'variable', 'reason' => CallableFact::OPEN_UNLOADABLE_TEMPLATE_CLASS, 'method' => $declared[0]]]
			: [];

		return new RenderContextFact(
			self::interfaceLabel($className),
			null,
			null,
			false,
			[],
			[],
			$openings,
			[],
			[],
			$variables,
			[],
		);
	}

	private static function interfaceLabel(string $className): string
	{
		return $className . ' (whose template class declares its variables)';
	}

	/**
	 * @param list<array{string, RenderContextFact}> $contexts
	 * @return Resolved
	 */
	private function aggregate(array $contexts): array
	{
		$resolved = ['vars' => [], 'maybe' => [], 'late' => [], 'open' => null];
		$names = [];
		foreach ($contexts as [$className, $context]) {
			foreach ($context->getVariables() as $name => $_) {
				$names[$name] = true;
			}

			foreach ($context->getOpenings() as $opening) {
				if (
					$opening['type'] === 'variable'
					&& $resolved['open'] === null
					&& $opening['reason'] === CallableFact::OPEN_UNLOADABLE_TEMPLATE_CLASS
				) {
					$resolved['open'] = sprintf(
						'its renderer %s declares the variables in %s, a class the analysis does not know while the template is'
							. ' analysed, so the variables of this template are not known completely',
						$className,
						$opening['method'],
					);
				} elseif ($opening['type'] === 'variable' && $resolved['open'] === null) {
					$resolved['open'] = sprintf(
						'its renderer %s %s in %s, so the variables of this template are not known completely',
						$className,
						self::opening($opening['reason']),
						$opening['method'],
					);
				}
			}
		}

		ksort($names, SORT_STRING);
		foreach (array_keys($names) as $name) {
			if (in_array($name, self::RESERVED, true)) {
				continue;
			}

			$types = [];
			$defining = null;
			$lacking = null;
			$maybe = null;
			foreach ($contexts as [, $context]) {
				$assignment = $context->getVariables()[$name] ?? null;
				if ($assignment === null) {
					$lacking ??= $context;

					continue;
				}

				$defining ??= $context;
				$types[$assignment['type']] = true;
				if (!$assignment['always']) {
					$maybe ??= [$context, $assignment['reason'] ?? 'conditionally'];
				}
			}

			if ($defining === null) {
				continue;
			}

			$resolved['vars'][$name] = $this->typeUnion()->ofKeys($types);
			if ($lacking !== null) {
				$resolved['maybe'][$name] = $defining->getLabel() === $lacking->getLabel()
					? sprintf('%s assigns it on some of its renders reaching this template only', $defining->getLabel())
					: sprintf(
						'it is assigned when %s renders this template, but not when %s does',
						$defining->getLabel(),
						$lacking->getLabel(),
					);
			} elseif ($maybe !== null) {
				$resolved['maybe'][$name] = sprintf(
					'%s assigns it only %s',
					$maybe[0]->getLabel(),
					RenderContextSelection::reasonFor($maybe[0]->getLabel(), $maybe[1]),
				);
			}
		}

		foreach ($contexts as [, $context]) {
			foreach ($context->getLateVariables() as $name) {
				if (!isset($names[$name])) {
					$resolved['late'][$name] ??= $context->getLabel() . ' assigns it only after rendering the template';
				}
			}
		}

		ksort($resolved['late'], SORT_STRING);

		return $resolved;
	}

	/**
	 * @param list<array{string, RenderContextFact, RenderContextFact}> $callers
	 * @return list<CallerCheck>
	 */
	private static function callerChecks(array $callers): array
	{
		$checks = [];
		foreach ($callers as [$site, $caller, $method]) {
			foreach ($caller->getOpenings() as $opening) {
				if ($opening['type'] === 'variable') {
					continue 2;
				}
			}

			$vars = [];
			foreach ($caller->getVariables() as $name => $assignment) {
				$vars[$name] = $assignment['always'] ? null : $assignment['reason'] ?? 'conditionally';
			}

			$checks[] = ['site' => $site, 'caller' => $caller->getLabel(), 'method' => $method->getLabel(), 'vars' => $vars];
		}

		return $checks;
	}

	private static function opening(string $reason): string
	{
		if ($reason === CallableFact::OPEN_PARAMETERS) {
			return 'passes template variables in an array it does not spell out';
		}

		if ($reason === CallableFact::OPEN_UNREAD_CALL) {
			return 'hands the template to code the trace does not read';
		}

		if ($reason === CallableFact::OPEN_STORED) {
			return 'stores the template where the trace does not follow it';
		}

		if ($reason === CallableFact::OPEN_RENDERER_UNREAD_CALL) {
			return 'hands itself to code the trace does not read';
		}

		if ($reason === CallableFact::OPEN_RENDERER_STORED) {
			return 'stores itself where the trace does not follow it';
		}

		if ($reason === CallableFact::OPEN_REPLACED) {
			return 'replaces its template with one the trace does not follow';
		}

		if ($reason === CallableFact::OPEN_UNATTRIBUTED) {
			return 'renders a template the trace does not see created';
		}

		return $reason === CallableFact::OPEN_INCLUDE
			? 'includes a file the trace does not follow'
			: 'assigns template variables with a dynamic name';
	}

	private function recordSource(): DiscoveryRecordSource
	{
		if ($this->recordSource === null) {
			$recordSource = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
			if (!$recordSource instanceof DiscoveryRecordSource) {
				throw new LogicException(
					self::RECORD_SOURCE_SERVICE_NAME . ' must be a DiscoveryRecordSource service.',
				);
			}

			$this->recordSource = $recordSource;
		}

		return $this->recordSource;
	}

	private function judge(): PairingJudge
	{
		if ($this->judge === null) {
			$judge = $this->container->getService(self::PAIRING_JUDGE_SERVICE_NAME);
			if (!$judge instanceof PairingJudge) {
				throw new LogicException(self::PAIRING_JUDGE_SERVICE_NAME . ' must be a PairingJudge service.');
			}

			$this->judge = $judge;
		}

		return $this->judge;
	}

	private function typeUnion(): TypeDescriptionUnion
	{
		return $this->typeUnion ??= new TypeDescriptionUnion($this->container->getByType(TypeStringResolver::class));
	}

}
