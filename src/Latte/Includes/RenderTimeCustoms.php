<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\TemplateParameterJoin;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWrites;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\ReflectionProvider;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function ksort;
use function ltrim;
use function serialize;
use function sprintf;
use function strcasecmp;
use function usort;
use const SORT_STRING;

/**
 * The filters and functions PHP code registers on a template or its engine before rendering it, read off the
 * renders of every renderer reaching the template; a name some renders do not register might not exist.
 *
 * @phpstan-type OpenSite array{class: string, method: string, reason: CallableFact::OPEN_*}
 * @phpstan-type Resolved array{filter: array<string, CallableFact>, function: array<string, CallableFact>, tag: array<string, CallableFact>, openfilter: list<OpenSite>, openfunction: list<OpenSite>, opentag: list<OpenSite>, witnessfilter: array<string, string>, witnessfunction: array<string, string>, witnesstag: array<string, string>, latefilter: array<string, string>, latefunction: array<string, string>, latetag: array<string, string>, contexts: list<array{string, RenderContextFact}>}
 */
final class RenderTimeCustoms
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	private const TYPES = ['filter', 'function', 'tag'];

	private Container $container;

	private TemplateNeighbourhood $neighbourhood;

	private OutsideTemplateWrites $outsideWrites;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private ?ReflectionProvider $reflectionProvider = null;

	/** @var array<string, Resolved> */
	private array $memo = [];

	public function __construct(
		Container $container,
		TemplateNeighbourhood $neighbourhood,
		OutsideTemplateWrites $outsideWrites,
		bool $enabled
	)
	{
		$this->outsideWrites = $outsideWrites;
		$this->container = $container;
		$this->neighbourhood = $neighbourhood;
		$this->enabled = $enabled;
	}

	/**
	 * @return array<string, CallableFact>
	 */
	public function filtersFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['filter'];
	}

	/**
	 * @return array<string, CallableFact>
	 */
	public function functionsFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['function'];
	}

	/**
	 * @return list<OpenSite>
	 */
	public function openFilterSitesFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['openfilter'];
	}

	/**
	 * @return list<OpenSite>
	 */
	public function openFunctionSitesFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['openfunction'];
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return array<string, string> name => why a name some renders register may still be missing
	 */
	public function witnessesFor(string $type, string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['witness' . $type];
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return array<string, string> name no render registers before rendering the template but some does after it
	 *   => that render
	 */
	public function lateFor(string $type, string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['late' . $type];
	}

	/**
	 * Why any template may have the name: a render of a file the analysis does not know registers it.
	 *
	 * @param 'filter'|'function'|'tag' $type
	 */
	public function anywhere(string $type, string $name, bool $caseSensitive = true): ?string
	{
		$customs = $this->outsideWrites->customsAnywhere()[$type] ?? [];
		foreach (array_map('strval', array_keys($customs)) as $registered) {
			if ($caseSensitive ? $registered === $name : strcasecmp($registered, $name) === 0) {
				return $customs[$registered];
			}
		}

		return null;
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return array{certain: bool, reason: string|null}|null
	 */
	public function availability(string $type, string $projectRelativePath, string $name, bool $configured): ?array
	{
		$availability = $this->availabilityOnKnownWays($type, $projectRelativePath, $name, $configured);
		$anywhere = $availability !== null && $availability['certain'] ? $this->anywhere($type, $name) : null;

		return $anywhere === null ? $availability : ['certain' => false, 'reason' => $anywhere];
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return array{certain: bool, reason: string|null}|null
	 */
	private function availabilityOnKnownWays(
		string $type,
		string $projectRelativePath,
		string $name,
		bool $configured
	): ?array
	{
		$contexts = $this->resolved($projectRelativePath)['contexts'];
		if ($contexts === []) {
			return $configured ? null : ['certain' => true, 'reason' => null];
		}

		$providing = null;
		$lacking = null;
		$maybe = null;
		foreach ($contexts as [$className, $context]) {
			$registration = $context->getRegistrations($type)[$name] ?? null;
			if ($registration !== null) {
				$providing ??= $context;
				if (!$registration['always']) {
					$maybe ??= sprintf(
						'%s registers it only %s',
						$context->getLabel(),
						RenderContextSelection::reasonFor(
							$context->getLabel(),
							$registration['reason'] ?? 'conditionally',
						),
					);
				}

				continue;
			}

			if ($configured && !$context->isEngine()) {
				$providing ??= $context;

				continue;
			}

			foreach ($context->getOpenings() as $opening) {
				if ($opening['type'] === $type) {
					$maybe ??= sprintf(
						'its renderer %s %s in %s, so the %ss of this template are not known completely',
						$className,
						self::registration($opening['reason'], $type),
						$opening['method'],
						$type,
					);

					continue 2;
				}
			}

			$lacking ??= $context;
		}

		if ($lacking === null) {
			return $maybe === null ? null : ['certain' => false, 'reason' => $maybe];
		}

		$why = $configured && $lacking->isEngine()
			? sprintf(
				'%s renders this template through a Latte\\Engine that does not register it',
				$lacking->getLabel(),
			)
			: null;
		if ($providing === null) {
			return $maybe === null
				? ['certain' => true, 'reason' => $why]
				: ['certain' => false, 'reason' => $maybe];
		}

		return [
			'certain' => false,
			'reason' => $why ?? sprintf(
				'it is registered when %s renders this template, but not when %s does',
				$providing->getLabel(),
				$lacking->getLabel(),
			),
		];
	}

	public function functionExists(string $name): bool
	{
		if ($this->reflectionProvider === null) {
			$this->reflectionProvider = $this->container->getByType(ReflectionProvider::class);
		}

		return $this->reflectionProvider->hasFunction(new FullyQualified(ltrim($name, '\\')), null);
	}

	/**
	 * @return Resolved
	 */
	private function resolved(string $projectRelativePath): array
	{
		if (array_key_exists($projectRelativePath, $this->memo)) {
			return $this->memo[$projectRelativePath];
		}

		return $this->memo[$projectRelativePath] = $this->resolve($projectRelativePath);
	}

	/**
	 * @return Resolved
	 */
	private function resolve(string $projectRelativePath): array
	{
		$resolved = [
			'filter' => [],
			'function' => [],
			'tag' => [],
			'openfilter' => [],
			'openfunction' => [],
			'opentag' => [],
			'witnessfilter' => [],
			'witnessfunction' => [],
			'witnesstag' => [],
			'latefilter' => [],
			'latefunction' => [],
			'latetag' => [],
			'contexts' => [],
		];
		if (!$this->enabled) {
			return $resolved;
		}

		/** @var array<string, array{string, RenderContextFact}> $selected */
		$selected = [];
		/** @var array<string, array{string, RenderContextFact}> $unrendered */
		$unrendered = [];
		foreach ($this->neighbourhood->renderingRecordsReaching($projectRelativePath) as $record) {
			$className = $record['class'];
			$facts = $this->recordSource()->factsFor($className);
			if (
				!Qualification::qualifies($facts)
				|| RenderContextSelection::rendersNoView(
					$facts,
					$record['kind'],
					$record['view'],
					$record['template'],
				)
			) {
				continue;
			}

			// A presenter renders only on its lifecycle paths: a record of one no path of which renders the template is
			// a way to it only when no rendered one is.
			$elsewhere = $facts->isLifecycleTraced()
				&& RenderContextSelection::isUnrendered(
					$facts,
					$record['kind'],
					$record['view'],
					$record['template'],
				);
			foreach (self::contextsReaching($className, $facts, $record) as $context) {
				if ($elsewhere) {
					$unrendered[serialize([$className, $context->toArray()])] = [$className, $context];
				} else {
					$selected[serialize([$className, $context->toArray()])] = [$className, $context];
				}
			}
		}

		$selected = TemplateParameterJoin::joined($selected);
		if ($selected === []) {
			$selected = TemplateParameterJoin::joined($unrendered);
		}

		ksort($selected, SORT_STRING);
		$contexts = array_values($selected);
		usort(
			$contexts,
			static fn (array $a, array $b): int => [$a[0], $a[1]->getLabel()] <=> [$b[0], $b[1]->getLabel()],
		);

		foreach (self::TYPES as $type) {
			self::aggregate($type, $contexts, $resolved);
		}

		$resolved['contexts'] = $contexts;

		return $resolved;
	}

	/**
	 * The renders of a renderer reaching the record's template; when no path of the renderer renders the template,
	 * what it registers anywhere, each as maybe.
	 *
	 * @param array{class: string, kind: string, view: string|null, template: string, possible: bool} $record
	 * @return list<RenderContextFact>
	 */
	private static function contextsReaching(string $className, PhpRenderFacts $facts, array $record): array
	{
		$reaching = RenderContextSelection::reaching($facts, $record['kind'], $record['view'], $record['template']);
		if ($reaching !== []) {
			return $reaching;
		}

		$ends = RenderContextSelection::endsReaching($facts, $record['kind'], $record['view'], $record['template']);
		if ($ends !== []) {
			return $ends;
		}

		if (RenderContextSelection::isUnrendered($facts, $record['kind'], $record['view'], $record['template'])) {
			return [self::classContext($className, $facts, RenderContextSelection::unrenderedReason($className))];
		}

		return $facts->getRenderContexts() === []
			? [self::classContext($className, $facts, null)]
			: $facts->getRenderContexts();
	}

	/**
	 * A renderer without a render the walk sees: its registrations anywhere, a conditional one as maybe, every one
	 * when no path of it renders the template.
	 */
	private static function classContext(
		string $className,
		PhpRenderFacts $facts,
		?string $unrendered
	): RenderContextFact
	{
		$registrations = [];
		foreach (['filter' => $facts->getFilters(), 'function' => $facts->getFunctions()] as $type => $callables) {
			$registrations[$type] = [];
			foreach ($callables as $name => $fact) {
				$always = $unrendered === null && $fact->getCertainty() === Certainty::HAPPENS;
				$registrations[$type][$name] = [
					'always' => $always,
					'fact' => $fact,
					'reason' => $always ? null : $unrendered ?? 'conditionally',
				];
			}
		}

		$openings = [];
		foreach (['filter' => $facts->getOpenFilterSites(), 'function' => $facts->getOpenFunctionSites()] as $type => $sites) {
			foreach ($sites as $site) {
				$openings[] = ['type' => $type, 'reason' => $site['reason'], 'method' => $site['method']];
			}
		}

		return new RenderContextFact(
			$className,
			null,
			null,
			false,
			$registrations['filter'],
			$registrations['function'],
			$openings,
			[],
			[],
		);
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @param list<array{string, RenderContextFact}> $contexts
	 * @param Resolved $resolved
	 */
	private static function aggregate(string $type, array $contexts, array &$resolved): void
	{
		$names = [];
		foreach ($contexts as [$className, $context]) {
			foreach ($context->getRegistrations($type) as $name => $_) {
				$names[$name] = true;
			}

			foreach ($context->getOpenings() as $opening) {
				if ($opening['type'] === $type) {
					$resolved['open' . $type][] = [
						'class' => $className,
						'method' => $opening['method'],
						'reason' => $opening['reason'],
					];
				}
			}
		}

		ksort($names, SORT_STRING);
		foreach ($names as $name => $_) {
			$fact = null;
			$defining = null;
			$lacking = null;
			$maybe = null;
			foreach ($contexts as [, $context]) {
				$registration = $context->getRegistrations($type)[$name] ?? null;
				if ($registration === null) {
					$lacking ??= $context;

					continue;
				}

				$defining ??= $context;
				$registered = $registration['fact']->renderedBy($context->getLabel());
				$fact = $fact === null ? $registered : $fact->mergedWith($registered);
				if (!$registration['always']) {
					$maybe ??= [$context, $registration['reason'] ?? 'conditionally'];
				}
			}

			if ($fact === null) {
				continue; // @codeCoverageIgnore every name comes from the registrations of a context
			}

			$resolved[$type][$name] = $fact;
			if ($lacking !== null) {
				$resolved['witness' . $type][$name] = $defining->getLabel() === $lacking->getLabel()
					? sprintf(
						'%s registers it on some of its renders reaching this template only',
						$defining->getLabel(),
					)
					: sprintf(
						'it is registered when %s renders this template, but not when %s does',
						$defining->getLabel(),
						$lacking->getLabel(),
					);
			} elseif ($maybe !== null) {
				$resolved['witness' . $type][$name] = sprintf(
					'%s registers it only %s',
					$maybe[0]->getLabel(),
					RenderContextSelection::reasonFor($maybe[0]->getLabel(), $maybe[1]),
				);
			}
		}

		foreach ($contexts as [, $context]) {
			foreach ($context->getLate($type) as $name) {
				if (!isset($names[$name])) {
					$resolved['late' . $type][$name] ??= $context->getLabel();
				}
			}
		}
	}

	private static function registration(string $reason, string $type): string
	{
		if ($reason === CallableFact::OPEN_UNREADABLE) {
			return 'registers ' . $type . 's it cannot read';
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
			: 'registers ' . $type . 's with a dynamic name';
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

}
