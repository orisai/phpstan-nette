<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use Nette\IOException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Declarations\TemplateClassProperties;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridBinding;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use function array_diff;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_shift;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function ksort;
use function serialize;
use function sha1;
use function sha1_file;
use function sort;
use function sprintf;
use function usort;
use const SORT_STRING;

final class TemplateEdgeIndex
{

	/** Why a finding on a template reached only by a site computing its target is possible. */
	public const POSSIBLE_TIP = 'The template is included by a tag whose target is not a constant.';

	private const LAYOUT_CHAIN_TAGS = ['import', 'layout', 'extends', 'includeblock'];

	private ?TargetExpressions $targetExpressions;

	private TemplateClassProperties $templateClassProperties;

	private LatteUniverse $universe;

	private LatteVersionAdapterAccessor $adapterAccessor;

	private ?LatteAnalysisCache $cache;

	private ?DiscoveryStore $discoveryStore;

	private bool $discoveryStoreEnabled;

	private bool $built = false;

	/** @var array<string, list<array{includer: string, site: IncludeTarget}>> */
	private array $incoming = [];

	/** @var array<string, list<IncludeTarget>> */
	private array $outgoing = [];

	/** @var array<string, list<array{includer: string, site: IncludeTarget}>> */
	private array $outsideIncoming = [];

	/** @var array<string, list<IncludeTarget>> */
	private array $outsideOutgoing = [];

	/** @var array<string, list<array{includer: string, site: IncludeTarget}>> */
	private array $discoveryIncoming = [];

	/** @var array<string, list<array{includer: string, site: IncludeTarget}>> */
	private array $possibleIncoming = [];

	/** @var array<string, array<string, true>> */
	private array $possibleTargets = [];

	/** @var array<string, list<string>> */
	private array $autoLayoutAncestors = [];

	/** @var array<string, string> a rendered template => why the automatic layouts of it are not known completely */
	private array $openAutoLayouts = [];

	/** @var array<string, Declarations> */
	private array $declarationsByHash = [];

	public function __construct(
		LatteUniverse $universe,
		LatteVersionAdapterAccessor $adapterAccessor,
		?LatteAnalysisCache $cache = null,
		?DiscoveryStore $discoveryStore = null,
		bool $discoveryStoreEnabled = false,
		?TemplateClassProperties $templateClassProperties = null,
		?TargetExpressions $targetExpressions = null
	)
	{
		$this->targetExpressions = $targetExpressions;
		$this->templateClassProperties = $templateClassProperties ?? TemplateClassProperties::runtime();
		$this->universe = $universe;
		$this->adapterAccessor = $adapterAccessor;
		$this->cache = $cache;
		$this->discoveryStore = $discoveryStore;
		$this->discoveryStoreEnabled = $discoveryStoreEnabled;
	}

	public function getTemplateClassProperties(): TemplateClassProperties
	{
		return $this->templateClassProperties;
	}

	public function getAdapterAccessor(): LatteVersionAdapterAccessor
	{
		return $this->adapterAccessor;
	}

	public function factsFor(string $absoluteFile): TemplateFacts
	{
		if ($this->cache === null) {
			return $this->readAndExtract($absoluteFile);
		}

		$data = $this->cache->rememberContentAddressed(
			$this->contentHashFor($absoluteFile),
			'latte-facts|' . $this->adapterAccessor->get()->family()->id() . '|'
				. $this->adapterAccessor->get()->factsSalt(),
			fn (): array => $this->readAndExtract($absoluteFile)->toArray(),
		);

		/** @var array{includeSites: list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>, blockNames: list<string>, defineNames: list<string>, topLevelVars: array<string, string>, topLevelDefaults: list<string>, blockDeclaredVars: array<string, array<string, string>>, blockDeclaredVarLines: array<string, array<string, int>>, lineMacros: array<int, list<array{name: string, column: int}>>, layoutMode: TemplateFacts::LAYOUT_MODE_*|null} $data */
		return TemplateFacts::fromArray($data);
	}

	/**
	 * The template's own declarations, read through the installed Latte's adapter.
	 */
	public function declarationsFor(string $absoluteFile): Declarations
	{
		return $this->findDeclarations($absoluteFile)
			?? new Declarations(null, null, [], [], [], [], [], null, [], [], []);
	}

	public function findDeclarations(string $absoluteFile): ?Declarations
	{
		try {
			$source = FileSystem::read($absoluteFile);
		} catch (IOException $e) {
			return null;
		}

		$hash = sha1($source);

		return $this->declarationsByHash[$hash] ??= $this->adapterAccessor->get()
			->extractFacts($source, $this->universe->relativePath($absoluteFile))
			->getDeclarations();
	}

	/**
	 * The ways the template is known to be reached, or, without any, the sites whose computed target may name it.
	 *
	 * @return list<array{includer: string, site: IncludeTarget}>
	 */
	public function incomingEdges(string $projectRelativePath): array
	{
		$this->build();
		$known = array_merge(
			$this->incoming[$projectRelativePath] ?? [],
			$this->outsideIncoming[$projectRelativePath] ?? [],
			$this->discoveryIncoming[$projectRelativePath] ?? [],
		);

		return $known === [] ? $this->possibleEdges($projectRelativePath) : $known;
	}

	/**
	 * The sites whose computed target may name the template.
	 *
	 * @return list<array{includer: string, site: IncludeTarget}>
	 */
	public function possibleEdges(string $projectRelativePath): array
	{
		$this->build();

		return $this->possibleIncoming[$projectRelativePath] ?? [];
	}

	/**
	 * The templates a computed target of the template may name.
	 *
	 * @return list<string>
	 */
	public function possibleTargets(string $projectRelativePath): array
	{
		$this->build();

		return array_map('strval', array_keys($this->possibleTargets[$projectRelativePath] ?? []));
	}

	/**
	 * Whether the template is one outside the analysed paths an analysed template may read.
	 */
	public function isOutside(string $projectRelativePath): bool
	{
		return $this->universe->outsideFile($projectRelativePath) !== null;
	}

	/**
	 * The include sites of a template outside the analysed paths that analysed templates reach.
	 *
	 * @return list<IncludeTarget>
	 */
	public function outsideSites(string $projectRelativePath): array
	{
		$this->build();

		return $this->outsideOutgoing[$projectRelativePath] ?? [];
	}

	/**
	 * The layouts the presenter's auto-layout lookup puts above this template, which no tag of it names; they feed
	 * block reachability only, never `outgoingSites()`.
	 *
	 * @return list<string>
	 */
	public function autoLayoutAncestors(string $projectRelativePath): array
	{
		$this->build();

		return $this->autoLayoutAncestors[$projectRelativePath] ?? [];
	}

	/**
	 * @return list<IncludeTarget>
	 */
	public function outgoingSites(string $projectRelativePath): array
	{
		$this->build();

		return $this->outgoing[$projectRelativePath] ?? [];
	}

	/**
	 * @return list<string>
	 */
	public function reachableBlockNames(string $projectRelativePath): array
	{
		$names = array_keys($this->reachableBlockOrigins($projectRelativePath));
		sort($names);

		return $names;
	}

	/**
	 * @return array<string, list<string>> reachable block name => the files declaring it
	 */
	public function reachableBlockOrigins(string $projectRelativePath): array
	{
		$this->build();

		$visited = [];
		$origins = $this->collectReachableBlockOrigins($projectRelativePath, $visited);

		// A layout's slot may be declared only by its extenders, transitively; all of them count, not the one rendering.
		$extenderVisited = [];
		$origins = $this->mergeOrigins(
			$origins,
			$this->collectExtenderBlockOrigins($projectRelativePath, $extenderVisited),
		);

		foreach ($origins as $name => $files) {
			$unique = array_values(array_unique($files));
			sort($unique);
			$origins[$name] = $unique;
		}

		return $origins;
	}

	/**
	 * The blocks a new template of the file has (`{include block from file}`): its own and those its layouts and
	 * imports give it.
	 *
	 * @return array{origins: array<string, list<string>>, open: bool} `open` when a layout or an import of that chain
	 *   is known at runtime only
	 */
	public function fileBlockOrigins(string $projectRelativePath): array
	{
		$this->build();

		$visited = [];
		$origins = $this->collectReachableBlockOrigins($projectRelativePath, $visited);
		foreach ($origins as $name => $files) {
			$unique = array_values(array_unique($files));
			sort($unique);
			$origins[$name] = $unique;
		}

		$open = false;
		foreach (array_map('strval', array_keys($visited)) as $rel) {
			$absolute = $this->readableFile($rel);
			if ($absolute === null) {
				continue;
			}

			foreach ($this->sitesOf($rel, $absolute) as $site) {
				if (
					$site->getKind() === IncludeTarget::KIND_DYNAMIC
					&& in_array($site->getTag(), self::LAYOUT_CHAIN_TAGS, true)
				) {
					$open = true;
				}
			}
		}

		return ['origins' => $origins, 'open' => $open];
	}

	/**
	 * Why a layout rendering the blocks of the file is not known: one of its layouts, or of the templates importing it.
	 *
	 * @return string|null null where every layout is known
	 */
	public function openLayout(string $projectRelativePath): ?string
	{
		$this->build();

		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while (($rel = array_shift($queue)) !== null) {
			if (isset($this->openAutoLayouts[$rel])) {
				return $this->openAutoLayouts[$rel];
			}

			$next = $this->autoLayoutAncestors[$rel] ?? [];
			$absolute = $this->readableFile($rel);
			foreach ($absolute === null ? [] : $this->sitesOf($rel, $absolute) as $site) {
				if (!EdgeScope::isLayoutTag($site->getTag())) {
					continue;
				}

				$layout = $site->getKind() === IncludeTarget::KIND_STATIC_FILE ? $site->getResolvedPath() : null;
				if ($layout === null) {
					return sprintf("the layout of '%s' is known only at runtime", $rel);
				}

				if ($this->readableFile($layout) === null) {
					return sprintf("the layout '%s' is not analysed", $layout);
				}

				$next[] = $layout;
			}

			foreach ($this->incomingEdges($rel) as $edge) {
				if ($edge['site']->getTag() === 'import') {
					$next[] = $edge['includer'];
				}
			}

			foreach ($next as $file) {
				if (!isset($visited[$file])) {
					$visited[$file] = true;
					$queue[] = $file;
				}
			}
		}

		return null;
	}

	/**
	 * The files a parent of the block may come from: the layouts and imports of the file, of the templates importing it
	 * and of those it embeds, whose blocks the blocks of the tag extend.
	 *
	 * @return array{origins: list<string>, open: bool} `open` as of fileBlockOrigins()
	 */
	public function parentBlockOrigins(string $projectRelativePath, string $block): array
	{
		$chains = [$projectRelativePath => true];
		$ownParent = false;
		$open = false;
		foreach ($this->outgoingSites($projectRelativePath) as $site) {
			if ($site->getTag() !== 'embed') {
				continue;
			}

			$ownParent = $ownParent || $site->getKind() === IncludeTarget::KIND_STATIC_BLOCK;
			$open = $open || $site->getKind() === IncludeTarget::KIND_DYNAMIC;
			if ($site->getResolvedPath() !== null) {
				$chains[$site->getResolvedPath()] = true;
			}
		}

		$importers = [$projectRelativePath];
		while (($imported = array_pop($importers)) !== null) {
			foreach ($this->incomingEdges($imported) as $edge) {
				if ($edge['site']->getTag() === 'import' && !isset($chains[$edge['includer']])) {
					$chains[$edge['includer']] = true;
					$importers[] = $edge['includer'];
				}
			}
		}

		$origins = [];
		foreach (array_map('strval', array_keys($chains)) as $rel) {
			$table = $this->fileBlockOrigins($rel);
			$origins = array_merge($origins, $table['origins'][$block] ?? []);
			$open = $open || $table['open'];
		}

		// A block embedded from the file itself may hold the parent
		$origins = array_values(array_unique(array_diff($origins, $ownParent ? [] : [$projectRelativePath])));
		sort($origins);

		return ['origins' => $origins, 'open' => $open];
	}

	public function targetExists(IncludeTarget $site): bool
	{
		if ($site->getKind() !== IncludeTarget::KIND_STATIC_FILE) {
			return false;
		}

		$resolvedPath = $site->getResolvedPath();
		if ($resolvedPath === null) {
			return false; // @codeCoverageIgnore a static file site always has a resolved path
		}

		$absolute = $this->absoluteFor($resolvedPath);

		return $absolute !== null && $this->universe->contains($absolute);
	}

	/**
	 * The file whose declarations and block tables a static file site reads: an analysed template, or one outside the
	 * analysed paths the universe lets be read.
	 */
	public function headerFile(IncludeTarget $site): ?string
	{
		if ($site->getKind() !== IncludeTarget::KIND_STATIC_FILE) {
			return null; // @codeCoverageIgnore the one caller asks only for a static file site
		}

		$resolvedPath = $site->getResolvedPath();
		if ($resolvedPath === null) {
			return null; // @codeCoverageIgnore a static file site always has a resolved path
		}

		return $this->readableFile($resolvedPath);
	}

	/**
	 * Every template a computed target may name, null where its strings are not all known.
	 *
	 * @return list<string>|null project-relative, whether or not they exist
	 */
	public function knownTargets(string $projectRelativePath, IncludeTarget $site): ?array
	{
		$paths = [];
		$absolute = $this->universe->absolutePath($projectRelativePath);
		$patterns = $site->getPatterns();
		foreach (PathPattern::withConstants($patterns, $this->constantStrings($absolute, $patterns)) as $target) {
			$path = PathPattern::hasValue($target)
				? null
				: $this->universe->targetPath($projectRelativePath, $target);
			if ($path === null) {
				return null;
			}

			$paths[$path] = true;
		}

		return $paths === [] ? null : array_map('strval', array_keys($paths));
	}

	public function readableFile(string $relativePath): ?string
	{
		$absolute = $this->absoluteFor($relativePath);
		if ($absolute !== null && $this->universe->contains($absolute)) {
			return $absolute;
		}

		return $this->universe->outsideFile($relativePath);
	}

	/**
	 * The templates outside the analysed universe this one reads the header of, absent and excluded ones included:
	 * its own static targets and those its block tables reach through layouts and imports, transitively.
	 *
	 * @return list<string>
	 */
	public function outsideReads(string $projectRelativePath): array
	{
		$this->build();

		$outside = [];
		foreach ($this->outgoingSites($projectRelativePath) as $site) {
			$resolvedPath = $site->getResolvedPath();
			if (
				$site->getKind() === IncludeTarget::KIND_STATIC_FILE
				&& $resolvedPath !== null
				&& !$this->targetExists($site)
			) {
				$outside[$resolvedPath] = true;
			}
		}

		$visited = [];
		$this->collectReachableBlockOrigins($projectRelativePath, $visited);
		foreach ($this->outgoingSites($projectRelativePath) as $site) {
			$resolvedPath = $site->getResolvedPath();
			if (
				$site->getBlock() !== null
				&& $site->getKind() === IncludeTarget::KIND_STATIC_FILE
				&& $resolvedPath !== null
			) {
				$this->collectReachableBlockOrigins($resolvedPath, $visited);
			}
		}

		foreach (array_map('strval', array_keys($visited)) as $rel) {
			$absolute = $this->absoluteFor($rel);
			if ($absolute !== null && $this->universe->contains($absolute)) {
				continue;
			}

			$outside[$rel] = true;
		}

		$outside = array_map('strval', array_keys($outside));
		sort($outside, SORT_STRING);

		return $outside;
	}

	public function manifest(): string
	{
		$lines = [];
		foreach ($this->universe->contentHashes() as $file => $hash) {
			$lines[] = $this->universe->relativePath($file) . "\x1f" . $hash;
		}

		sort($lines);

		return sha1(implode("\n", $lines));
	}

	private function build(): void
	{
		if ($this->built) {
			return;
		}

		$this->built = true;

		$maps = $this->cache === null
			? $this->fold()
			: $this->cache->rememberByManifest('latte-edgeidx', $this->manifest(), fn (): array => $this->fold());

		/** @var array{incoming: array<string, list<array{includer: string, site: array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}}>>, outgoing: array<string, list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>>} $maps */
		$this->incoming = $this->hydrateIncoming($maps['incoming']);
		$this->outgoing = $this->hydrateOutgoing($maps['outgoing']);

		// Not cached with the folded maps: their key holds neither a PHP class, an outside template nor a store record.
		$this->resolveConstantTargets();
		$this->ingestPossible();
		$this->ingestOutside();
		$this->ingestDiscovery();
	}

	/**
	 * Makes a site whose target PHP constants give a static one.
	 */
	private function resolveConstantTargets(): void
	{
		$resolvedAny = false;
		foreach ($this->outgoing as $rel => $sites) {
			$this->outgoing[$rel] = [];
			$absolute = $this->universe->absolutePath($rel);
			foreach ($sites as $site) {
				$resolved = $this->resolveConstantTarget($rel, $absolute, $site);
				$this->outgoing[$rel][] = $resolved;
				if ($resolved !== $site && $this->targetExists($resolved)) {
					$this->incoming[(string) $resolved->getResolvedPath()][] = ['includer' => $rel, 'site' => $resolved];
					$resolvedAny = true;
				}
			}
		}

		if ($resolvedAny) {
			$this->incoming = self::sortedEdges($this->incoming);
		}
	}

	private function resolveConstantTarget(string $template, string $absolute, IncludeTarget $site): IncludeTarget
	{
		if ($site->getKind() !== IncludeTarget::KIND_DYNAMIC) {
			return $site;
		}

		$target = PathPattern::exact(
			$site->getPatterns(),
			$this->constantStrings($absolute, $site->getPatterns()),
		);
		$path = $target === null ? null : $this->universe->targetPath($template, $target);

		return $path === null ? $site : $site->resolvedTo($path);
	}

	/**
	 * The strings of the PHP constants of the patterns.
	 *
	 * @param list<string> $patterns
	 * @return array<string, list<string>>
	 */
	private function phpConstants(array $patterns): array
	{
		$constants = [];
		foreach ($patterns as $pattern) {
			foreach (PathPattern::variables($pattern) as $name) {
				$string = PathPattern::isConstant($name) ? $this->templateClassProperties->constantString($name) : null;
				if ($string !== null) {
					$constants[$name] = [$string];
				}
			}
		}

		return $constants;
	}

	/**
	 * @return list<IncludeTarget>
	 */
	private function sitesOf(string $rel, string $absolute): array
	{
		return array_map(
			fn (IncludeTarget $site): IncludeTarget => $this->resolveConstantTarget($rel, $absolute, $site),
			$this->factsFor($absolute)->getIncludeSites(),
		);
	}

	/**
	 * Adds the edges into and out of the templates outside the analysed paths that analysed templates reach, through
	 * any number of outside templates, so an analysed template only an outside one includes is reached.
	 */
	private function ingestOutside(): void
	{
		/** @var array<string, list<array{includer: string, site: IncludeTarget}>> $incoming */
		$incoming = [];
		$queue = [];
		foreach ($this->outgoing as $rel => $sites) {
			foreach ($sites as $site) {
				$target = $this->outsideTarget($site);
				if ($target !== null) {
					$incoming[$target][] = ['includer' => $rel, 'site' => $site];
					$queue[] = $target;
				}
			}
		}

		$visited = [];
		while ($queue !== []) {
			$rel = array_pop($queue);
			if (isset($visited[$rel])) {
				continue;
			}

			$visited[$rel] = true;
			$absolute = $this->universe->outsideFile($rel);
			if ($absolute === null) {
				continue; // @codeCoverageIgnore only a readable outside template is queued
			}

			$sites = $this->sitesOf($rel, $absolute);
			$this->outsideOutgoing[$rel] = $sites;
			foreach ($sites as $site) {
				$resolvedPath = $site->getResolvedPath();
				if ($resolvedPath === null) {
					continue;
				}

				if ($this->targetExists($site)) {
					$incoming[$resolvedPath][] = ['includer' => $rel, 'site' => $site];

					continue;
				}

				$target = $this->outsideTarget($site);
				if ($target !== null) {
					$incoming[$target][] = ['includer' => $rel, 'site' => $site];
					$queue[] = $target;
				}
			}
		}

		$incoming = self::sortedEdges($incoming);
		ksort($incoming);

		$this->outsideIncoming = $incoming;
	}

	private function outsideTarget(IncludeTarget $site): ?string
	{
		$resolvedPath = $site->getResolvedPath();
		if (
			$site->getKind() !== IncludeTarget::KIND_STATIC_FILE
			|| $resolvedPath === null
			|| $this->targetExists($site)
			|| $this->universe->outsideFile($resolvedPath) === null
		) {
			return null;
		}

		return $resolvedPath;
	}

	/**
	 * @return array{incoming: array<string, list<array{includer: string, site: array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}}>>, outgoing: array<string, list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>>}
	 */
	private function fold(): array
	{
		/** @var array<string, list<array{includer: string, site: IncludeTarget}>> $incoming */
		$incoming = [];
		/** @var array<string, list<IncludeTarget>> $outgoing */
		$outgoing = [];

		foreach ($this->universe->files() as $absoluteFile) {
			$rel = $this->universe->relativePath($absoluteFile);
			$sites = $this->factsFor($absoluteFile)->getIncludeSites();
			$outgoing[$rel] = $sites;

			foreach ($sites as $site) {
				$resolvedPath = $site->getResolvedPath();
				if ($resolvedPath === null || !$this->targetExists($site)) {
					continue;
				}

				$incoming[$resolvedPath][] = ['includer' => $rel, 'site' => $site];
			}
		}

		return [
			'incoming' => $this->lowerIncoming(self::sortedEdges($incoming)),
			'outgoing' => $this->lowerOutgoing($outgoing),
		];
	}

	/**
	 * @param array<string, list<array{includer: string, site: IncludeTarget}>> $incoming
	 * @return array<string, list<array{includer: string, site: IncludeTarget}>>
	 */
	private static function sortedEdges(array $incoming): array
	{
		foreach ($incoming as &$edges) {
			usort($edges, static function (array $a, array $b): int {
				$byIncluder = $a['includer'] <=> $b['includer'];

				return $byIncluder !== 0 ? $byIncluder : $a['site']->getLatteLine() <=> $b['site']->getLatteLine();
			});
		}

		unset($edges);

		return $incoming;
	}

	private function ingestPossible(): void
	{
		$templates = null;
		$possible = [];
		foreach ($this->outgoing as $rel => $sites) {
			foreach ($sites as $site) {
				if ($site->getKind() !== IncludeTarget::KIND_DYNAMIC || $site->getPatterns() === []) {
					continue;
				}

				$templates ??= array_map(
					fn (string $file): string => $this->universe->relativePath($file),
					$this->universe->files(),
				);
				$constants = $this->constantStrings($this->universe->absolutePath($rel), $site->getPatterns());
				foreach (PathPattern::matching($site->getPatterns(), $constants, $rel, $templates) as $target) {
					$possible[$target][] = ['includer' => $rel, 'site' => $site->possiblyTo($target)];
					$this->possibleTargets[$rel][$target] = true;
				}
			}
		}

		$this->possibleIncoming = self::sortedEdges($possible);
	}

	/**
	 * The strings of what gives the values of the patterns: constants, variables only literals give a value, and any
	 * expression PHPStan gives constant strings, its variables typed as the template declares them.
	 *
	 * @param list<string> $patterns
	 * @return array<string, list<string>>
	 */
	private function constantStrings(string $absolute, array $patterns): array
	{
		$constants = $this->phpConstants($patterns);
		foreach ($patterns as $pattern) {
			foreach (PathPattern::variables($pattern) as $name) {
				if (PathPattern::isConstant($name) || isset($constants[$name])) {
					continue;
				}

				$expression = PathPattern::expressionOf($name);
				$source = FileSystem::read($absolute);
				$types = $this->declaredTypes($absolute, $source);
				$strings = $expression === null
					? ConstantVariable::strings($source, $name, $types[$name] ?? null)
					: null;
				$strings ??= $this->targetExpressions === null
					? null
					: $this->targetExpressions->strings($expression ?? '$' . $name, $types);
				if ($strings !== null) {
					$constants[$name] = $strings;
				}
			}
		}

		return $constants;
	}

	/**
	 * @return array<string, string> the types of the variables the template declares and never assigns
	 */
	private function declaredTypes(string $absolute, string $source): array
	{
		$declarations = $this->declarationsFor($absolute);
		$class = $declarations->getTemplateTypeClass();
		$types = $declarations->getHeaderVarTypes()
			+ ($class === null ? [] : ($this->templateClassProperties->of($class) ?? []));
		foreach ($types as $name => $_) {
			if (ConstantVariable::isWritten($source, $name)) {
				unset($types[$name]);
			}
		}

		return $types;
	}

	/**
	 * Adds a class-to-file marker edge per renderer class and record marker, so a template reached only from PHP is
	 * not unreached, and the auto-layout edges the records imply.
	 */
	private function ingestDiscovery(): void
	{
		if ($this->discoveryStore === null || !$this->discoveryStoreEnabled) {
			return;
		}

		/** @var array<string, array<string, array<string, true>>> $markers */
		$markers = [];
		/** @var array<string, array<string, true>> $renderedByClass */
		$renderedByClass = [];
		/** @var array<string, array<string, true>> $layoutsByClass */
		$layoutsByClass = [];

		/** @var array<string, list<array{includer: string, site: IncludeTarget}>> $incoming */
		$incoming = [];
		foreach ($this->discoveryStore->allLinkedTemplates() as $rel) {
			foreach ($this->discoveryStore->bindingsForTemplate($rel) as $record) {
				foreach ($this->bindingEdges($rel, $record['binding'] ?? '') as $edge) {
					$incoming[$rel][] = $edge;
				}
			}

			foreach ($this->discoveryStore->openLayoutsForTemplate($rel) as $record) {
				if ($this->looksForALayout($rel)) {
					$this->openAutoLayouts[$rel] ??= sprintf('%s sets a layout that is not known', $record['class']);
				}
			}

			foreach ($this->discoveryStore->recordsForTemplate($rel) as $record) {
				// Without the certainty: records differing only in it state the same wiring.
				$marker = $record['view'] === null ? $record['kind'] : $record['kind'] . ':' . $record['view'];
				$markers[$rel][$record['class']][$marker] = true;

				if ($record['kind'] === CandidatePath::KIND_LAYOUT) {
					$layoutsByClass[$record['class']][$rel] = true;
				} else {
					$renderedByClass[$record['class']][$rel] = true;
				}
			}
		}

		foreach ($markers as $rel => $byClass) {
			foreach ($byClass as $className => $classMarkers) {
				foreach (array_keys($classMarkers) as $marker) {
					$incoming[$rel][] = [
						'includer' => $className,
						'site' => new IncludeTarget(
							IncludeTarget::TAG_DISCOVERY,
							IncludeTarget::KIND_DISCOVERY,
							$marker,
							null,
							'',
							0,
						),
					];
				}
			}
		}

		/** @var array<string, array<string, true>> $ancestors */
		$ancestors = [];
		foreach ($renderedByClass as $className => $renderedRels) {
			foreach (array_keys($layoutsByClass[$className] ?? []) as $layoutRel) {
				foreach (array_keys($renderedRels) as $renderedRel) {
					if ($renderedRel === $layoutRel || !$this->looksForALayout($renderedRel)) {
						continue;
					}

					$layoutAbsolute = $this->absoluteFor($layoutRel);
					if ($layoutAbsolute === null || !$this->universe->contains($layoutAbsolute)) {
						$this->openAutoLayouts[$renderedRel] ??= sprintf("its layout '%s' is not analysed", $layoutRel);

						continue;
					}

					$ancestors[$renderedRel][$layoutRel] = true;
					$incoming[$layoutRel][] = [
						'includer' => $renderedRel,
						'site' => new IncludeTarget(
							'layout',
							IncludeTarget::KIND_STATIC_FILE,
							$layoutRel,
							$layoutRel,
							'',
							0,
						),
					];
				}
			}
		}

		$this->discoveryIncoming = $this->canonicalDiscoveryEdges($incoming);

		$sortedAncestors = [];
		foreach ($ancestors as $rel => $layoutRels) {
			$layoutRels = array_keys($layoutRels);
			sort($layoutRels);
			$sortedAncestors[$rel] = $layoutRels;
		}

		ksort($sortedAncestors);

		$this->autoLayoutAncestors = $sortedAncestors;
	}

	/**
	 * The edges a binding record gives its template: from each include site of a component library's template it names,
	 * passing what the record typed.
	 *
	 * @return list<array{includer: string, site: IncludeTarget}>
	 */
	private function bindingEdges(string $rel, string $payload): array
	{
		$edges = [];
		foreach (DatagridBinding::decode($payload) as $binding) {
			$absolute = $this->universe->outsideFile($binding['template']);
			if ($absolute === null) {
				continue;
			}

			foreach ($this->factsFor($absolute)->getIncludeSites() as $site) {
				if ($site->getKind() !== IncludeTarget::KIND_DYNAMIC || $site->getRawTarget() !== $binding['target']) {
					continue;
				}

				$edges[] = [
					'includer' => $binding['template'],
					'site' => new IncludeTarget(
						$site->getTag(),
						IncludeTarget::KIND_STATIC_FILE,
						$rel,
						$rel,
						'',
						$site->getLatteLine(),
						null,
						$binding['provided'],
					),
				];
			}
		}

		return $edges;
	}

	/**
	 * Sorts and deduplicates the discovery edges, so `incomingEdges()` is identical whatever order they were assembled in.
	 *
	 * @param array<string, list<array{includer: string, site: IncludeTarget}>> $incoming
	 * @return array<string, list<array{includer: string, site: IncludeTarget}>>
	 */
	private function canonicalDiscoveryEdges(array $incoming): array
	{
		$canonical = [];
		foreach ($incoming as $rel => $edges) {
			usort($edges, static fn (array $a, array $b): int => self::edgeIdentity($a) <=> self::edgeIdentity($b));

			$deduplicated = [];
			$previous = null;
			foreach ($edges as $edge) {
				$identity = self::edgeIdentity($edge);
				if ($identity === $previous) {
					continue;
				}

				$deduplicated[] = $edge;
				$previous = $identity;
			}

			$canonical[$rel] = $deduplicated;
		}

		ksort($canonical);

		return $canonical;
	}

	/**
	 * @param array{includer: string, site: IncludeTarget} $edge
	 * @return array{string, string, string, int, string}
	 */
	private static function edgeIdentity(array $edge): array
	{
		$site = $edge['site'];

		return [
			$edge['includer'],
			$site->getKind(),
			$site->getRawTarget(),
			$site->getLatteLine(),
			$site->getProvided() === null ? '' : serialize($site->getProvided()),
		];
	}

	/**
	 * Whether Nette looks for a layout of the rendered template: always under `{layout auto}`, never under another `{layout}`/`{extends}`, else
	 * only when the template declares a block.
	 */
	private function looksForALayout(string $renderedRel): bool
	{
		$renderedAbsolute = $this->absoluteFor($renderedRel);
		if ($renderedAbsolute === null || !$this->universe->contains($renderedAbsolute)) {
			return false;
		}

		$facts = $this->factsFor($renderedAbsolute);
		$mode = $facts->getLayoutMode();

		if ($mode === TemplateFacts::LAYOUT_MODE_AUTO) {
			return true;
		}

		if ($mode !== null) {
			return false;
		}

		return $facts->getBlockNames() !== [] || $facts->getDefineNames() !== [];
	}

	/**
	 * @param array<string, true> $visited
	 * @return array<string, list<string>>
	 */
	private function collectReachableBlockOrigins(string $rel, array &$visited): array
	{
		if (isset($visited[$rel])) {
			return [];
		}

		$visited[$rel] = true;

		$absolute = $this->readableFile($rel);
		if ($absolute === null) {
			return [];
		}

		$facts = $this->factsFor($absolute);
		$origins = [];
		foreach (array_merge($facts->getBlockNames(), $facts->getDefineNames()) as $name) {
			$origins[$name][] = $rel;
		}

		foreach ($this->sitesOf($rel, $absolute) as $site) {
			if (
				$site->getKind() !== IncludeTarget::KIND_STATIC_FILE
				|| !in_array($site->getTag(), self::LAYOUT_CHAIN_TAGS, true)
			) {
				continue;
			}

			$resolvedPath = $site->getResolvedPath();
			if ($resolvedPath === null) {
				continue; // @codeCoverageIgnore a static file site always has a resolved path
			}

			$origins = $this->mergeOrigins($origins, $this->collectReachableBlockOrigins($resolvedPath, $visited));
		}

		foreach ($this->autoLayoutAncestors[$rel] ?? [] as $layoutRel) {
			$origins = $this->mergeOrigins($origins, $this->collectReachableBlockOrigins($layoutRel, $visited));
		}

		return $origins;
	}

	/**
	 * @param array<string, true> $visited
	 * @return array<string, list<string>>
	 */
	private function collectExtenderBlockOrigins(string $rel, array &$visited): array
	{
		if (isset($visited[$rel])) {
			return [];
		}

		$visited[$rel] = true;

		$origins = [];
		foreach ($this->incomingEdges($rel) as $edge) {
			if (!in_array($edge['site']->getTag(), self::LAYOUT_CHAIN_TAGS, true)) {
				continue;
			}

			$childRel = $edge['includer'];
			$absolute = $this->readableFile($childRel);
			if ($absolute === null) {
				continue; // @codeCoverageIgnore a layout edge comes from a readable template
			}

			$facts = $this->factsFor($absolute);
			foreach (array_merge($facts->getBlockNames(), $facts->getDefineNames()) as $name) {
				$origins[$name][] = $childRel;
			}

			$origins = $this->mergeOrigins($origins, $this->collectExtenderBlockOrigins($childRel, $visited));
		}

		return $origins;
	}

	/**
	 * @param array<string, list<string>> $a
	 * @param array<string, list<string>> $b
	 * @return array<string, list<string>>
	 */
	private function mergeOrigins(array $a, array $b): array
	{
		foreach ($b as $name => $files) {
			foreach ($files as $file) {
				$a[$name][] = $file;
			}
		}

		return $a;
	}

	private function readAndExtract(string $absoluteFile): TemplateFacts
	{
		try {
			$source = FileSystem::read($absoluteFile);
		} catch (IOException $e) {
			return new TemplateFacts([], [], [], [], [], [], [], []);
		}

		return $this->adapterAccessor->get()
			->extractFacts($source, $this->universe->relativePath($absoluteFile))
			->getTemplateFacts();
	}

	private function contentHashFor(string $absoluteFile): string
	{
		$hashes = $this->universe->contentHashes();
		if (isset($hashes[$absoluteFile])) {
			return $hashes[$absoluteFile];
		}

		$hash = sha1_file($absoluteFile);

		return $hash === false ? sha1($absoluteFile) : $hash;
	}

	/** The absolute path of a project-relative one, null for an empty universe. */
	private function absoluteFor(string $relativePath): ?string
	{
		return $this->universe->files() === [] ? null : $this->universe->absolutePath($relativePath);
	}

	/**
	 * @param array<string, list<array{includer: string, site: IncludeTarget}>> $incoming
	 * @return array<string, list<array{includer: string, site: array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}}>>
	 */
	private function lowerIncoming(array $incoming): array
	{
		$lowered = [];
		foreach ($incoming as $target => $edges) {
			$lowered[$target] = array_map(
				static fn (array $edge): array => ['includer' => $edge['includer'], 'site' => $edge['site']->toArray()],
				$edges,
			);
		}

		return $lowered;
	}

	/**
	 * @param array<string, list<IncludeTarget>> $outgoing
	 * @return array<string, list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>>
	 */
	private function lowerOutgoing(array $outgoing): array
	{
		$lowered = [];
		foreach ($outgoing as $rel => $sites) {
			$lowered[$rel] = array_map(static fn (IncludeTarget $site): array => $site->toArray(), $sites);
		}

		return $lowered;
	}

	/**
	 * @param array<string, list<array{includer: string, site: array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}}>> $lowered
	 * @return array<string, list<array{includer: string, site: IncludeTarget}>>
	 */
	private function hydrateIncoming(array $lowered): array
	{
		$hydrated = [];
		foreach ($lowered as $target => $edges) {
			$hydrated[$target] = array_map(fn (array $edge): array => $this->hydrateEdge($edge), $edges);
		}

		return $hydrated;
	}

	/**
	 * @param array{includer: string, site: array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}} $edge
	 * @return array{includer: string, site: IncludeTarget}
	 */
	private function hydrateEdge(array $edge): array
	{
		return ['includer' => $edge['includer'], 'site' => IncludeTarget::fromArray($edge['site'])];
	}

	/**
	 * @param array<string, list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>> $lowered
	 * @return array<string, list<IncludeTarget>>
	 */
	private function hydrateOutgoing(array $lowered): array
	{
		$hydrated = [];
		foreach ($lowered as $rel => $sites) {
			$hydrated[$rel] = array_map(
				static fn (array $site): IncludeTarget => IncludeTarget::fromArray($site),
				$sites,
			);
		}

		return $hydrated;
	}

}
