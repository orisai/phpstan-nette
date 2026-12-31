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
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUses;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWrites;
use OriPhpstan\Nette\Latte\Declarations\HandedTypeDescriptions;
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

/**
 * The template variables PHP code assigns before rendering a template, read off the renders of every renderer
 * reaching it directly or through an includer; a variable some renders do not assign is possibly undefined.
 *
 * @phpstan-type Resolved array{vars: array<string, string>, maybe: array<string, string>, late: array<string, string>, open: string|null}
 * @phpstan-type Way array{class: string, sure: bool, variables: array<string, array<string, string>|null>, open: bool, declares: string|null}
 * @phpstan-type CallerCheck array{site: string, caller: string, method: string, vars: array<string, string|null>}
 */
final class RendererVariables
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	public const PAIRING_JUDGE_SERVICE_NAME = 'lattePairingJudge';

	private const RESERVED = ['this'];

	private Container $container;

	private ?TypeDescriptionUnion $typeUnion = null;

	private ?HandedTypeDescriptions $handedTypes = null;

	private DiscoveryStore $store;

	private TemplateEdgeIndex $index;

	private bool $includeIsolation;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private ?PairingJudge $judge = null;

	private FactoryProvidedVars $factoryProvidedVars;

	private OutsideTemplateWrites $outsideWrites;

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
		FactoryProvidedVars $factoryProvidedVars,
		OutsideTemplateWrites $outsideWrites
	)
	{
		$this->outsideWrites = $outsideWrites;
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
	 * The renders of the template by its own renderers, without its includers', each with what it gives to the variables.
	 *
	 * @return list<Way> `sure`: whether the render is known to be of the template; `variables`: per variable the code
	 *         giving it a value, in words, with the type of the value, null where not known; `declares`: the template
	 *         class whose properties the variables are
	 */
	public function waysTo(string $projectRelativePath): array
	{
		$entries = [];
		$unsure = [];
		foreach ($this->enabled ? $this->store->recordsForTemplate($projectRelativePath) : [] as $record) {
			$className = $record['class'];
			$facts = $this->recordSource()->factsFor($className);
			if (
				!Qualification::qualifies($facts)
				|| RenderContextSelection::rendersNoView($facts, $record['kind'], $record['view'], $projectRelativePath)
			) {
				continue;
			}

			$reaching = RenderContextSelection::reaching(
				$facts,
				$record['kind'],
				$record['view'],
				$projectRelativePath,
			);
			if ($reaching === []) {
				$reaching = RenderContextSelection::endsReaching(
					$facts,
					$record['kind'],
					$record['view'],
					$projectRelativePath,
				);
			}

			if ($reaching === []) {
				$entries[$className] = [$className, self::lackingContext($className)];
				$unsure[$className] = true;
			}

			foreach ($reaching as $context) {
				$key = $className . "\0" . $context->getLabel() . "\0" . sha1(serialize($context->toArray()));
				$anyFile = RenderContextSelection::rendersAnyFile($context);
				$entries[$key] = [$className, $anyFile ? self::lackingContext($className) : $context];
				if ($anyFile || RenderContextSelection::reachesOnlyByPattern($context, $projectRelativePath)) {
					$unsure[$key] = true;
				}
			}
		}

		$ways = [];
		foreach (TemplateParameterJoin::joined($entries) as $key => [$className, $context]) {
			$declared = $context->isEngine() || $this->tracesVariables($this->recordSource()->factsFor($className))
				? null
				: $this->factoryProvidedVars->declaredVariablesOf($className);
			$templateClass = $declared[0] ?? null;
			$variables = [];
			foreach (array_keys($context->getVariables()) as $name) {
				$writes = $context->getWritesOf($name);
				$variables[$name] = $writes === [] ? null : $writes;
			}

			foreach ($declared[1] ?? [] as $name => $type) {
				if ($type !== 'mixed') {
					$variables[$name] = [
						sprintf('the property %s::$%s, declared for %s', $templateClass, $name, $className) => $type,
					];
				}
			}

			$open = $declared !== null && $declared[1] === null;
			foreach ($context->getOpenings() as $opening) {
				$open = $open || $opening['type'] === 'variable';
			}

			$ways[] = [
				'class' => $className,
				'sure' => !isset($unsure[$key]),
				'variables' => $variables,
				'open' => $open,
				'declares' => $templateClass,
			];
		}

		return $ways;
	}

	/**
	 * Whether code outside the renders followed may write the variable of a template of the renderer.
	 */
	public function isWrittenOutside(string $rendererClass, string $name): bool
	{
		$writes = $this->outsideWrites->writesOnto($rendererClass);

		return isset($writes[$name])
			|| isset($writes[FileUses::ANY_NAME])
			|| isset($this->outsideWrites->writesAnywhere()[$name]);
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
		$recorded = false;
		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while ($queue !== []) {
			$template = array_pop($queue);
			$records = $this->store->recordsForTemplate($template);
			$recorded = $recorded || $records !== [];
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

				// A template above, or a presenter, that no path renders is a way here only when no rendered one is.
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
			if ($selected === [] && !$recorded) {
				$resolved['open'] = $this->openRender();
			}

			return $this->withWritesAnywhere($resolved);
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

		$resolved = $this->withWritesAnywhere($this->withOutsideWrites($this->aggregate($contexts), $contexts));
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

	/**
	 * Whether what PHP assigns is what the template gets: its template class is DefaultTemplate, the bridge's
	 * Template or unnamed; any other class declares the template's variables.
	 */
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

	/**
	 * The renders of a renderer whose template class declares its variables: those through an engine of its own as
	 * traced, every other way as the class declares.
	 *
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
		$others = [];
		foreach (self::contextsReaching($className, $facts, $kind, $view, $template) as $context) {
			if ($context->isEngine()) {
				$engine[] = $context;
			} else {
				$others[] = $context;
			}
		}

		if ($others !== [] || $engine === []) {
			$declared = $this->factoryProvidedVars->declaredVariablesOf($className);
			if ($declared !== null && $declared[1] !== null) {
				$declared[1] = $this->withTraced($declared[1], $others);
			}

			$engine[] = self::interfaceContext($className, $declared);
		}

		return $engine;
	}

	/**
	 * The declared variables, each with what the values the renders write to it know more than the declaration.
	 *
	 * @param array<string, string> $declared
	 * @param list<RenderContextFact> $contexts
	 * @return array<string, string>
	 */
	private function withTraced(array $declared, array $contexts): array
	{
		foreach ($declared as $name => $type) {
			$types = [];
			$always = true;
			foreach ($contexts as $context) {
				$assignment = $context->getVariables()[$name] ?? null;
				$always = $always && $assignment !== null && $assignment['always'] && $context->getOpenings() === [];
				if ($assignment !== null) {
					$types[$assignment['type']] = true;
				}
			}

			if ($types !== []) {
				$value = $this->typeUnion()->ofKeys($types);
				$declared[$name] = $this->handedTypes()->declared(
					$type,
					$always ? $value : $this->handedTypes()->replaceable($value),
				);
			}
		}

		return $declared;
	}

	/**
	 * A renderer without a render the walk sees: its assignments anywhere, a conditional one as maybe, every one when
	 * no path of it renders the template.
	 */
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

	/**
	 * A way to the template no known render takes, or one that hands it none of the includer's variables.
	 */
	private static function lackingContext(string $label): RenderContextFact
	{
		return new RenderContextFact($label, null, null, false, [], [], [], [], [], [], []);
	}

	/**
	 * A render through a template class that declares the variables; a class PHP cannot load leaves them open.
	 *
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
			foreach ($contexts as [$className, $context]) {
				$assignment = $context->getVariables()[$name] ?? null;
				if ($assignment === null) {
					$lacking ??= $context;

					continue;
				}

				$defining ??= $context;
				$types[$this->handedTypes()->ofRenderer($assignment['type'], $className)] = true;
				if (!$assignment['always']) {
					$maybe ??= [$context, $assignment['reason'] ?? 'conditionally'];
				}
			}

			if ($defining === null) {
				continue; // @codeCoverageIgnore every name comes from the variables of a context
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
	 * Adds what code outside the render paths may write on the template of a renderer and no render assigns, as
	 * possibly defined.
	 *
	 * @param Resolved $resolved
	 * @param list<array{string, RenderContextFact}> $contexts
	 * @return Resolved
	 */
	private function withOutsideWrites(array $resolved, array $contexts): array
	{
		foreach ($contexts as [$className]) {
			foreach ($className === '' ? [] : $this->outsideWrites->writesOnto(
				$className,
			) as $name => [$owner, $site]) {
				if ($name === FileUses::ANY_NAME) {
					$resolved['open'] ??= sprintf(
						'variables of names the analysis does not know are assigned on a template of %s in %s, so the variables'
							. ' of this template are not known completely',
						$owner,
						$site,
					);

					continue;
				}

				if (isset($resolved['vars'][$name])) {
					$resolved['vars'][$name] = $this->handedTypes()->replaceable($resolved['vars'][$name]);

					continue;
				}

				if (in_array($name, self::RESERVED, true)) {
					continue;
				}

				$resolved['vars'][$name] = 'mixed';
				$resolved['maybe'][$name] = sprintf(
					'it is assigned on a template of %s in %s, outside the render paths the analysis follows',
					$owner,
					$site,
				);
				unset($resolved['late'][$name]);
			}
		}

		ksort($resolved['vars'], SORT_STRING);

		return $resolved;
	}

	/**
	 * Adds what any template may be given and no render of this one assigns, as possibly defined; an open set has it.
	 *
	 * @param Resolved $resolved
	 * @return Resolved
	 */
	private function withWritesAnywhere(array $resolved): array
	{
		foreach ($resolved['open'] !== null ? [] : $this->outsideWrites->writesAnywhere() as $name => $reason) {
			if (isset($resolved['vars'][$name])) {
				$resolved['vars'][$name] = $this->handedTypes()->replaceable($resolved['vars'][$name]);

				continue;
			}

			if (in_array($name, self::RESERVED, true)) {
				continue;
			}

			$resolved['vars'][$name] = 'mixed';
			$resolved['maybe'][$name] = $reason;
			unset($resolved['late'][$name]);
		}

		ksort($resolved['vars'], SORT_STRING);

		return $resolved;
	}

	/**
	 * Why the variables of a template no known render renders are not known: a render that may be of any template.
	 */
	private function openRender(): ?string
	{
		$render = $this->outsideWrites->openRender();

		return $render === null
			? null
			: $render . ', which may be this one, so its variables are not known completely';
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
				// @codeCoverageIgnoreStart the extension wires the service to this class
				throw new LogicException(
					self::RECORD_SOURCE_SERVICE_NAME . ' must be a DiscoveryRecordSource service.',
				);
				// @codeCoverageIgnoreEnd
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
				// @codeCoverageIgnoreStart the extension wires the service to this class
				throw new LogicException(self::PAIRING_JUDGE_SERVICE_NAME . ' must be a PairingJudge service.');
				// @codeCoverageIgnoreEnd
			}

			$this->judge = $judge;
		}

		return $this->judge;
	}

	private function handedTypes(): HandedTypeDescriptions
	{
		return $this->handedTypes ??= new HandedTypeDescriptions(
			$this->container->getByType(TypeStringResolver::class),
		);
	}

	private function typeUnion(): TypeDescriptionUnion
	{
		return $this->typeUnion ??= new TypeDescriptionUnion($this->container->getByType(TypeStringResolver::class));
	}

}
