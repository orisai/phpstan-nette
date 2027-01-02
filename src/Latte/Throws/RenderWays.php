<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Throws;

use OriPhpstan\Nette\Latte\Cache\LatteTemplateValueExtension;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Parser\Parser;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_pop;
use function count;
use function file_get_contents;
use function in_array;
use function strpos;

/**
 * Whether every known way to render a part of a template leads through a `{try}`: the tags including the template or
 * rendering the block, through the templates and blocks holding those tags.
 *
 * @phpstan-import-type RenderCall from RenderCalls
 */
final class RenderWays
{

	public const MAIN_METHOD = 'latteMain';

	private const LAYOUT_TAGS = ['layout', 'extends'];

	private const IMPORT_TAG = 'import';

	private const TABLE_TAGS = ['layout', 'extends', 'import', 'includeblock'];

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	private Parser $parser;

	/** @var array<string, RenderCalls|null> */
	private array $calls = [];

	public function __construct(TemplateEdgeIndex $index, LatteUniverse $universe, Parser $parser)
	{
		$this->index = $index;
		$this->universe = $universe;
		$this->parser = $parser;
	}

	/**
	 * Whether what the method of the compiled template throws is always caught by a `{try}` around a tag rendering it.
	 */
	public function areCaught(string $template, string $method, DependencyTracker $scope): bool
	{
		$caught = false;
		$queue = [[$template, $method]];
		$visited = [$template . "\0" . $method => true];
		while ($queue !== []) {
			[$current, $currentMethod] = array_pop($queue);
			$ways = $this->isMain($currentMethod)
				? $this->waysToFile($current, null, $scope)
				: $this->waysToBlock($current, $currentMethod, $scope);
			if ($ways === null || $ways === []) {
				return false;
			}

			foreach ($ways as $way) {
				if ($way === true) {
					$caught = true;

					continue;
				}

				$key = $way[0] . "\0" . $way[1];
				if (!isset($visited[$key])) {
					$visited[$key] = true;
					$queue[] = $way;
				}
			}
		}

		return $caught;
	}

	/**
	 * Whether the method is the content of a snippet, which an AJAX request renders on its own.
	 */
	public function isSnippet(string $template, string $method, DependencyTracker $scope): bool
	{
		$calls = $this->callsOf($template, $scope);
		$block = $calls === null ? null : $calls->getBlock($method);

		return $block !== null && $block[0] === RenderCalls::SNIPPET_LAYER;
	}

	/**
	 * @param string|null $block the block `{include block from file}` renders, null for the content of the file
	 * @return list<true|array{string, string}>|null each caught, or what renders it; null where PHP renders it
	 */
	private function waysToFile(string $template, ?string $block, DependencyTracker $scope): ?array
	{
		$ways = [];
		$edges = $this->index->incomingEdges($template);
		foreach ($this->index->possibleEdges($template) as $edge) {
			if (!in_array($edge, $edges, true)) {
				$edges[] = $edge;
			}
		}

		foreach ($edges as $edge) {
			$site = $edge['site'];
			if ($site->getBlock() !== $block) {
				continue;
			}

			if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
				if ($block === null) {
					return null;
				}

				continue;
			}

			if (in_array($site->getTag(), [...self::LAYOUT_TAGS, self::IMPORT_TAG], true)) {
				$ways[] = [$edge['includer'], self::MAIN_METHOD];

				continue;
			}

			$found = $this->waysAt($edge['includer'], $site, $scope);
			if ($found === []) {
				return null;
			}

			$ways = [...$ways, ...$found];
		}

		return $ways;
	}

	/**
	 * @return list<true|array{string, string}>
	 */
	private function waysAt(string $includer, IncludeTarget $site, DependencyTracker $scope): array
	{
		$calls = $this->callsOf($includer, $scope);
		$ways = [];
		foreach ($calls === null ? [] : $calls->getCalls() as $call) {
			if (
				$call['kind'] === RenderCalls::FILE
				&& $call['line'] === $site->getLatteLine()
				&& ($call['target'] === null || $call['target'] === $site->getRawTarget())
			) {
				$ways[] = self::way($includer, $call);
			}
		}

		return $ways;
	}

	/**
	 * @return list<true|array{string, string}>|null
	 */
	private function waysToBlock(string $template, string $method, DependencyTracker $scope): ?array
	{
		$calls = $this->callsOf($template, $scope);
		if ($calls === null) {
			return null; // @codeCoverageIgnore the template holding the method is read
		}

		$block = $calls->getBlock($method);
		if ($block !== null && $block[0] === RenderCalls::SNIPPET_LAYER) {
			return null;
		}

		if ($block !== null && $block[0] !== 0) {
			return $this->waysToEmbedded($template, $calls, $block, $scope);
		}

		$ways = [];
		foreach ($block === null ? [$template] : $this->sharingBlocks($template) as $other) {
			if ($other !== $template && $block !== null && !$this->mentions($other, $block[1], $scope)) {
				continue;
			}

			$otherCalls = $other === $template ? $calls : $this->callsOf($other, $scope);
			if ($otherCalls === null) {
				continue;
			}

			$isMainRun = $this->isMainRun($other);
			foreach ($otherCalls->getCalls() as $call) {
				if (
					self::rendersBlock($call, $otherCalls, $other === $template ? $method : null, $block[1] ?? null)
					&& ($isMainRun || !$this->isMain($call['method']))
				) {
					$ways[] = self::way($other, $call);
				}
			}
		}

		foreach ($block === null ? [] : $this->waysToFile($template, $block[1], $scope) ?? [] as $way) {
			$ways[] = $way;
		}

		return $ways;
	}

	/**
	 * The ways to a block in the body of an `{embed}`: the tag, unless the embedded template renders it in a `{try}`.
	 *
	 * @param array{int|string, string} $block
	 * @return list<true|array{string, string}>
	 */
	private function waysToEmbedded(
		string $template,
		RenderCalls $calls,
		array $block,
		DependencyTracker $scope
	): array
	{
		$ways = [];
		foreach ($calls->getCalls() as $call) {
			if ($call['layer'] !== $block[0]) {
				continue;
			}

			$ways[] = !$call['caught'] && $this->isCaughtInEmbedded($template, $call, $block[1], $scope)
				? true
				: self::way($template, $call);
		}

		return $ways;
	}

	/**
	 * @param RenderCall $embed
	 */
	private function isCaughtInEmbedded(
		string $template,
		array $embed,
		string $block,
		DependencyTracker $scope
	): bool
	{
		$rendered = 0;
		foreach ($this->index->outgoingSites($template) as $site) {
			if (
				$site->getTag() !== 'embed'
				|| $site->getLatteLine() !== $embed['line']
				|| ($embed['target'] !== null && $site->getRawTarget() !== $embed['target'])
			) {
				continue;
			}

			$target = $site->getResolvedPath();
			if ($target === null) {
				return false;
			}

			$calls = $this->callsOf($target, $scope);
			if ($calls === null) {
				continue;
			}

			foreach ($calls->getCalls() as $call) {
				if (!self::rendersBlock($call, $calls, null, $block)) {
					continue;
				}

				if (!$call['caught']) {
					return false;
				}

				$rendered++;
			}
		}

		return $rendered > 0;
	}

	/**
	 * @param RenderCall $call
	 * @param string|null $method the method of the block in the template of the call
	 */
	private static function rendersBlock(array $call, RenderCalls $calls, ?string $method, ?string $block): bool
	{
		if ($call['kind'] === RenderCalls::BLOCK) {
			return $call['target'] === $block;
		}

		if ($call['kind'] !== RenderCalls::METHOD) {
			return false;
		}

		return $method !== null
			? $call['target'] === $method
			: $block !== null && in_array($call['target'], $calls->methodsOf($block), true);
	}

	/**
	 * The templates whose blocks the template renders and which render its blocks: itself, the layouts and the imports it
	 * takes blocks from, and the templates taking them from it.
	 *
	 * @return list<string>
	 */
	private function sharingBlocks(string $template): array
	{
		$sharing = [$template => true];
		$queue = [$template];
		while ($queue !== []) {
			$current = array_pop($queue);
			foreach ($this->sourcesOfBlocks($current) as $source) {
				if (!isset($sharing[$source])) {
					$sharing[$source] = true;
					$queue[] = $source;
				}
			}
		}

		$queue = [$template];
		$takers = [$template => true];
		while ($queue !== []) {
			$current = array_pop($queue);
			foreach ($this->index->incomingEdges($current) as $edge) {
				$taker = $edge['includer'];
				if (isset($takers[$taker]) || !in_array($edge['site']->getTag(), self::TABLE_TAGS, true)) {
					continue;
				}

				$takers[$taker] = true;
				$sharing[$taker] = true;
				$queue[] = $taker;
				foreach ($this->sourcesOfBlocks($taker) as $source) {
					$sharing[$source] = true;
				}
			}
		}

		return array_map('strval', array_keys($sharing));
	}

	/**
	 * @return list<string>
	 */
	private function sourcesOfBlocks(string $template): array
	{
		$sources = $this->index->autoLayoutAncestors($template);
		foreach ($this->index->outgoingSites($template) as $site) {
			$target = $site->getResolvedPath();
			if (
				$target !== null
				&& $site->getBlock() === null
				&& in_array($site->getTag(), self::TABLE_TAGS, true)
				&& $this->index->readableFile($target) !== null
			) {
				$sources[] = $target;
			}
		}

		return $sources;
	}

	/**
	 * Whether the content of the template is rendered, not only its blocks by a layout or by the template importing it.
	 */
	private function isMainRun(string $template): bool
	{
		if ($this->index->autoLayoutAncestors($template) !== []) {
			return false;
		}

		foreach ($this->index->outgoingSites($template) as $site) {
			if (in_array($site->getTag(), self::LAYOUT_TAGS, true)) {
				return false;
			}
		}

		$edges = $this->index->incomingEdges($template);
		foreach ($edges as $edge) {
			if ($edge['site']->getTag() !== self::IMPORT_TAG) {
				return true;
			}
		}

		return count($edges) === 0;
	}

	private function isMain(string $method): bool
	{
		return in_array($method, [self::MAIN_METHOD, 'lattePrepare'], true);
	}

	private function mentions(string $template, string $block, DependencyTracker $scope): bool
	{
		$this->track($template, $scope);
		$source = @file_get_contents($this->universe->absolutePath($template));

		return $source !== false && strpos($source, $block) !== false;
	}

	private function callsOf(string $template, DependencyTracker $scope): ?RenderCalls
	{
		$this->track($template, $scope);
		if (!array_key_exists($template, $this->calls)) {
			$file = $this->index->readableFile($template);
			$this->calls[$template] = $file === null ? null : new RenderCalls($this->parser->parseFile($file));
		}

		return $this->calls[$template];
	}

	/** The content of a template decides, which a file dependency would pass on only with the members it declares. */
	private function track(string $template, DependencyTracker $scope): void
	{
		$scope->trackValueDependency(
			LatteTemplateValueExtension::class,
			LatteTemplateValueExtension::outsideKey($template),
		);
	}

	/**
	 * @param RenderCall $call
	 * @return true|array{string, string}
	 */
	private static function way(string $template, array $call)
	{
		return $call['caught'] ? true : [$template, $call['method']];
	}

}
