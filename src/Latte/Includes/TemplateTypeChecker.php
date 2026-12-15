<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingVerdict;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\ReflectionProvider;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function basename;
use function count;
use function dirname;
use function implode;
use function in_array;
use function ksort;
use function lcfirst;
use function sort;
use function sprintf;
use function strncmp;
use function strrpos;
use function substr;
use const SORT_STRING;

/**
 * The template-side checks of the discovery store (orphan template, missing template, `{templateType}` mismatch and
 * requirement), all answered once per analysis over the merged collected data.
 */
final class TemplateTypeChecker
{

	public const MISMATCH_IDENTIFIER = 'orisai.nette.latte.templateTypeMismatch';

	public const MISSING_IDENTIFIER = 'orisai.nette.latte.templateMissing';

	public const REQUIRED_IDENTIFIER = 'orisai.nette.latte.templateTypeRequired';

	public const ORPHAN_IDENTIFIER = 'orisai.nette.latte.orphanTemplate';

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	public const PAIRING_JUDGE_SERVICE_NAME = 'lattePairingJudge';

	public const REFLECTION_PROVIDER_SERVICE_NAME = 'reflectionProvider';

	private const LATTE_SUFFIX = '.latte';

	/**
	 * The fallback channels of the template-class pairing; a verdict resting on one means nothing in the renderer
	 * named a template class.
	 */
	private const FLOOR_CHANNELS = [
		TemplateClassFact::CHANNEL_FACTORY_DEFAULT,
		TemplateClassFact::CHANNEL_TEMPLATE_FLOOR,
	];

	private Container $container;

	private DiscoveryStore $store;

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	private FirstPartyPaths $firstPartyPaths;

	private bool $enabled;

	private bool $discoveryStoreEnabled;

	private bool $templateTypeRequired;

	private ?DiscoveryRecordSource $recordSource = null;

	private ?PairingJudge $judge = null;

	private ?ReflectionProvider $reflectionProvider = null;

	/** @var array<string, true>|null */
	private ?array $liveTemplates = null;

	/** @var array<string, string>|null */
	private ?array $firstLinkedTemplates = null;

	/** @var array<string, list<string>>|null */
	private ?array $uncalledRenders = null;

	/** @var list<array{class: string, name: string}> */
	private array $conventionNameSites = [];

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		Container $container,
		DiscoveryStore $store,
		TemplateEdgeIndex $index,
		LatteUniverse $universe,
		array $firstPartyPaths,
		bool $enabled,
		bool $discoveryStoreEnabled,
		bool $templateTypeRequired
	)
	{
		$this->container = $container;
		$this->store = $store;
		$this->index = $index;
		$this->universe = $universe;
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->enabled = $enabled;
		$this->discoveryStoreEnabled = $discoveryStoreEnabled;
		$this->templateTypeRequired = $templateTypeRequired;
	}

	/**
	 * @param list<string> $analysedTemplates
	 * @param list<array{path: string, class: string|null, line: int}> $templateTypeDeclarations
	 * @param list<array{class: string, name: string}> $conventionNameSites
	 * @return list<array{file: string, diagnostic: Diagnostic}>
	 */
	public function checkAggregate(
		array $analysedTemplates,
		array $templateTypeDeclarations,
		array $conventionNameSites
	): array
	{
		if (!$this->enabled || !$this->discoveryStoreEnabled) {
			return [];
		}

		// Without any link the liveness fixpoint has no roots and every template would be an orphan.
		if ($this->store->allLinkedTemplates() === []) {
			return [];
		}

		$this->conventionNameSites = $conventionNameSites;
		$this->liveTemplates = null;
		$this->firstLinkedTemplates = null;
		$this->uncalledRenders = null;

		// Collected data arrives in the order the workers finished in.
		$templates = [];
		foreach ($analysedTemplates as $relPath) {
			$templates[$relPath] = true;
		}

		ksort($templates, SORT_STRING);

		$declarationsByPath = [];
		foreach ($templateTypeDeclarations as $declaration) {
			$declarationsByPath[$declaration['path']] = $declaration;
		}

		$missingByHost = $this->missingByHost();

		$findings = [];
		foreach (array_keys($templates) as $relPath) {
			$file = $this->universe->projectRoot() . '/' . $relPath;

			foreach ($missingByHost[$relPath] ?? [] as $diagnostic) {
				$findings[] = ['file' => $file, 'diagnostic' => $diagnostic];
			}

			$declaration = $declarationsByPath[$relPath] ?? null;
			if ($declaration !== null) {
				foreach ($this->checkRenderers($declaration['class'], $declaration['line'], $relPath) as $diagnostic) {
					$findings[] = ['file' => $file, 'diagnostic' => $diagnostic];
				}
			}

			foreach ($this->checkReachability($relPath) as $diagnostic) {
				$findings[] = ['file' => $file, 'diagnostic' => $diagnostic];
			}
		}

		return $findings;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkRenderers(
		?string $templateTypeClass,
		int $templateTypeLine,
		string $projectRelativePath
	): array
	{
		$diagnostics = [];
		foreach ($this->linkedClasses($projectRelativePath) as $className) {
			$facts = $this->recordSource()->factsFor($className);

			// judge() throws on non-qualifying facts.
			if (!Qualification::qualifies($facts)) {
				continue;
			}

			$verdict = $this->judge()->judge($facts);

			if (
				$verdict->getOpaques() !== []
				|| $verdict->getPrimaryClass() === TemplateClassFact::DYNAMIC_CLASS_NAME
			) {
				continue;
			}

			$diagnostics = array_merge(
				$diagnostics,
				$templateTypeClass === null
					? $this->checkTemplateTypeRequired($className, $verdict)
					: $this->checkTemplateTypeMismatch(
						$templateTypeClass,
						$className,
						$verdict,
						$templateTypeLine,
					),
			);
		}

		return $diagnostics;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkTemplateTypeMismatch(
		string $templateTypeClass,
		string $className,
		PairingVerdict $verdict,
		int $templateTypeLine
	): array
	{
		$primaryClass = $verdict->getPrimaryClass();
		$reflectionProvider = $this->reflectionProvider();

		// Either missing class is reported elsewhere (unknownType, LattePairingRule).
		if (!$reflectionProvider->hasClass($templateTypeClass) || !$reflectionProvider->hasClass($primaryClass)) {
			return [];
		}

		// A declaration may widen: every member read off the declared class exists on a subtype.
		if ($reflectionProvider->getClass($primaryClass)->is($templateTypeClass)) {
			return [];
		}

		return [
			new Diagnostic(
				self::MISMATCH_IDENTIFIER,
				sprintf(
					'Template declares {templateType %s} but renderer %s pairs %s.',
					$templateTypeClass,
					$className,
					$primaryClass,
				),
				$templateTypeLine,
			),
		];
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkTemplateTypeRequired(string $className, PairingVerdict $verdict): array
	{
		if (!$this->templateTypeRequired || !in_array($verdict->getPrimaryChannel(), self::FLOOR_CHANNELS, true)) {
			return [];
		}

		return [
			new Diagnostic(
				self::REQUIRED_IDENTIFIER,
				sprintf(
					'Template has no {templateType} and renderer %s pairs the default template class.',
					$className,
				),
				1,
			),
		];
	}

	/**
	 * The missing-template findings of every renderer, each hosted once, on the renderer's first linked template.
	 *
	 * @return array<string, list<Diagnostic>> host template => findings
	 */
	private function missingByHost(): array
	{
		$classNames = array_keys($this->firstLinkedTemplates());
		sort($classNames, SORT_STRING);

		$byHost = [];
		foreach ($classNames as $className) {
			$facts = $this->recordSource()->factsFor($className);

			if (!Qualification::qualifies($facts)) {
				continue;
			}

			foreach ($this->missingDiagnostics($className, $facts) as $diagnostic) {
				$byHost[$this->firstLinkedTemplates()[$className]][] = $diagnostic;
			}
		}

		return $byHost;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function missingDiagnostics(string $className, PhpRenderFacts $facts): array
	{
		$discovery = $facts->getDiscovery();

		// An opaque locator or a non-literal setView() leaves the candidate set unknown, not empty.
		if ($discovery === null || $discovery->getOpaques() !== [] || $facts->hasOpenViewSet()) {
			return [];
		}

		// An abstract renderer never runs; its concrete descendants report on their own.
		$reflectionProvider = $this->reflectionProvider();
		if (
			!ScriptUnit::is($className)
			&& $reflectionProvider->hasClass($className)
			&& $reflectionProvider->getClass($className)->isAbstract()
		) {
			return [];
		}

		$diagnostics = [];
		foreach ($discovery->getViewCandidates() as $view => $candidates) {
			if (
				$candidates === []
				|| !self::resolvesATemplateFile($facts, (string) $view, $candidates)
			) {
				continue;
			}

			foreach ($candidates as $candidate) {
				if ($candidate->exists()) {
					continue 2;
				}
			}

			$diagnostics[] = new Diagnostic(
				self::MISSING_IDENTIFIER,
				sprintf(
					'No template file found for %s::%s (tried: %s).',
					$className,
					$view,
					implode(', ', array_map(
						static fn ($candidate): string => $candidate->getPath(),
						$candidates,
					)),
				),
				1,
			);
		}

		return $diagnostics;
	}

	/**
	 * Whether the view reaches the template file resolution: the renderer wrote a file for it, or a traced path sends
	 * its template with no file set.
	 *
	 * @param list<CandidatePath> $candidates
	 */
	private static function resolvesATemplateFile(PhpRenderFacts $facts, string $view, array $candidates): bool
	{
		foreach ($candidates as $candidate) {
			if ($candidate->getKind() !== CandidatePath::KIND_FORMULA) {
				return true;
			}
		}

		foreach ($facts->getRenderContexts() as $context) {
			if ($context->getView() === $view && $context->isConventional()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkReachability(string $projectRelativePath): array
	{
		if (
			!$this->inAppScope($projectRelativePath)
			|| array_key_exists($projectRelativePath, $this->liveTemplates())
		) {
			return [];
		}

		// Never with a fixer: the check under-detects usage, so a reported orphan may be rendered.
		return [
			new Diagnostic(
				self::ORPHAN_IDENTIFIER,
				'No analysable render, include or layout path reaches this template file.',
				1,
				$this->orphanTip($projectRelativePath),
			),
		];
	}

	private function orphanTip(string $projectRelativePath): ?string
	{
		$tips = [];
		$methods = $this->uncalledRenders()[$projectRelativePath] ?? [];
		if ($methods !== []) {
			$tips[] = sprintf(
				'It is rendered only by %s, which no call that may run enters.',
				implode(', ', $methods),
			);
		}

		$includers = $this->unreachableIncludersTip($projectRelativePath);
		if ($includers !== null) {
			$tips[] = $includers;
		}

		return $tips === [] ? null : implode(' ', $tips);
	}

	/**
	 * @return array<string, list<string>> the methods no call that may run enters by the template they would render
	 */
	private function uncalledRenders(): array
	{
		if ($this->uncalledRenders !== null) {
			return $this->uncalledRenders;
		}

		$renders = [];
		foreach ($this->store->linkedClasses() as $className) {
			$discovery = $this->recordSource()->factsFor($className)->getDiscovery();
			foreach ($discovery === null ? [] : $discovery->getUncalledRenders() as $template => $methods) {
				foreach ($methods as $method) {
					$renders[$template][$method] = true;
				}
			}
		}

		$sorted = [];
		foreach ($renders as $template => $methods) {
			$methods = array_keys($methods);
			sort($methods, SORT_STRING);
			$sorted[$template] = $methods;
		}

		return $this->uncalledRenders = $sorted;
	}

	/**
	 * A tip naming an orphan's includers, all of them orphans too; a tip, as tips take no part in baseline matching.
	 */
	private function unreachableIncludersTip(string $projectRelativePath): ?string
	{
		$includers = [];
		foreach ($this->index->incomingEdges($projectRelativePath) as $edge) {
			if ($edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY) {
				continue; // @codeCoverageIgnore a template with a discovery record is a live root, never an orphan
			}

			$includers[$edge['includer']] = true;
		}

		if ($includers === []) {
			return null;
		}

		$names = array_keys($includers);
		sort($names, SORT_STRING);

		return sprintf('Included only from templates that are themselves unreachable: %s.', implode(', ', $names));
	}

	/**
	 * The templates reached from the ones a PHP renderer renders, through static include, import and layout edges and
	 * the auto-layout edges, computed once per run.
	 *
	 * @return array<string, true>
	 */
	private function liveTemplates(): array
	{
		if ($this->liveTemplates !== null) {
			return $this->liveTemplates;
		}

		$roots = [];
		foreach ($this->store->allLinkedTemplates() as $rel) {
			$roots[$rel] = true;
		}

		foreach ($this->renderedByFacts() as $rel) {
			$roots[$rel] = true;
		}

		foreach ($this->conventionNameRoots() as $rel) {
			$roots[$rel] = true;
		}

		$queue = array_keys($roots);
		sort($queue, SORT_STRING);

		$live = $roots;

		for ($index = 0; $index < count($queue); $index++) {
			foreach ($this->successors($queue[$index]) as $target) {
				if (array_key_exists($target, $live)) {
					continue;
				}

				$live[$target] = true;
				$queue[] = $target;
			}
		}

		return $this->liveTemplates = $live;
	}

	/**
	 * Every existing candidate of every linked renderer class, not only the one the store records as chosen.
	 *
	 * @return list<string>
	 */
	private function renderedByFacts(): array
	{
		$rendered = [];
		foreach ($this->store->linkedClasses() as $className) {
			$discovery = $this->recordSource()->factsFor($className)->getDiscovery();
			if ($discovery === null) {
				continue;
			}

			$candidateLists = $discovery->getViewCandidates();
			$candidateLists[] = $discovery->getLayoutCandidates();

			foreach ($candidateLists as $candidates) {
				foreach ($candidates as $candidate) {
					$path = $candidate->getPath();
					if (!$candidate->exists() || strncmp($path, '/', 1) === 0) {
						continue;
					}

					$rendered[$path] = true;
				}
			}
		}

		$paths = array_keys($rendered);
		sort($paths, SORT_STRING);

		return $paths;
	}

	/**
	 * The convention candidates with the basename a call site sets on the class's template file name, as liveness
	 * roots only.
	 *
	 * @return list<string>
	 */
	private function conventionNameRoots(): array
	{
		$roots = [];
		foreach ($this->conventionNameSites as $site) {
			$discovery = $this->recordSource()->factsFor($site['class'])->getDiscovery();
			if ($discovery === null) {
				continue;
			}

			$defaultBasename = lcfirst(self::shortClassName($site['class'])) . self::LATTE_SUFFIX;
			$overrideBasename = lcfirst($site['name']) . self::LATTE_SUFFIX;

			foreach ($discovery->getViewCandidates() as $candidates) {
				foreach ($candidates as $candidate) {
					$path = $candidate->getPath();
					if (
						$candidate->getKind() !== CandidatePath::KIND_CONVENTION
						|| strncmp($path, '/', 1) === 0
						|| basename($path) !== $defaultBasename
					) {
						continue;
					}

					$directory = dirname($path);
					$override = $directory === '.' ? $overrideBasename : $directory . '/' . $overrideBasename;

					if ($this->universe->contains($this->universe->projectRoot() . '/' . $override)) {
						$roots[$override] = true;
					}
				}
			}
		}

		$paths = array_keys($roots);
		sort($paths, SORT_STRING);

		return $paths;
	}

	private static function shortClassName(string $className): string
	{
		$separator = strrpos($className, '\\');

		return $separator === false ? $className : (string) substr($className, $separator + 1);
	}

	/**
	 * @return list<string>
	 */
	private function successors(string $projectRelativePath): array
	{
		$targets = [];
		foreach ($this->index->outgoingSites($projectRelativePath) as $site) {
			$resolvedPath = $site->getResolvedPath();
			if ($resolvedPath === null || !$this->index->targetExists($site)) {
				continue;
			}

			$targets[$resolvedPath] = true;
		}

		foreach ($this->index->autoLayoutAncestors($projectRelativePath) as $layoutRel) {
			$targets[$layoutRel] = true;
		}

		$list = array_keys($targets);
		sort($list, SORT_STRING);

		return $list;
	}

	private function inAppScope(string $projectRelativePath): bool
	{
		return $this->firstPartyPaths->contains(
			$this->universe->projectRoot() . '/' . $projectRelativePath,
		);
	}

	/**
	 * @return list<string>
	 */
	private function linkedClasses(string $projectRelativePath): array
	{
		$classNames = [];
		foreach ($this->store->recordsForTemplate($projectRelativePath) as $record) {
			$classNames[$record['class']] = true;
		}

		return array_keys($classNames);
	}

	/**
	 * @return array<string, string>
	 */
	private function firstLinkedTemplates(): array
	{
		if ($this->firstLinkedTemplates === null) {
			$firstLinked = [];
			foreach ($this->store->allLinkedTemplates() as $relPath) {
				foreach ($this->store->recordsForTemplate($relPath) as $record) {
					if (array_key_exists($record['class'], $firstLinked)) {
						continue;
					}

					$firstLinked[$record['class']] = $relPath;
				}
			}

			$this->firstLinkedTemplates = $firstLinked;
		}

		return $this->firstLinkedTemplates;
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

	private function reflectionProvider(): ReflectionProvider
	{
		if ($this->reflectionProvider === null) {
			$reflectionProvider = $this->container->getService(self::REFLECTION_PROVIDER_SERVICE_NAME);
			if (!$reflectionProvider instanceof ReflectionProvider) {
				// @codeCoverageIgnoreStart PHPStan registers the service under this name
				throw new LogicException(
					self::REFLECTION_PROVIDER_SERVICE_NAME . ' must be a ReflectionProvider service.',
				);
				// @codeCoverageIgnoreEnd
			}

			$this->reflectionProvider = $reflectionProvider;
		}

		return $this->reflectionProvider;
	}

}
