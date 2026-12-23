<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use function array_keys;
use function array_map;
use function array_pop;
use function implode;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_quote;
use function preg_split;
use function strpos;
use function trim;

/**
 * The forms open where the tags of a template stand: the one the template opened around them, else those of the
 * places the template or the block is rendered at, through includes, layouts, embeds and calls of blocks.
 *
 * @phpstan-type Opening array{references: list<ControlReference>, site: FormSite|null, opened: OpenedForms}
 */
final class OpenForms
{

	private const LAYOUT_TAGS = ['layout', 'extends'];

	private const VALUE_PATTERN = '~\{\$[^{}]*+\}|\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*+(?:\[[^\]]*+\]|->[a-zA-Z_][a-zA-Z0-9_]*+)*+~';

	private FormMacroCollector $collector;

	private FormShapeCache $cache;

	private ?TemplateEdgeIndex $edges;

	private ?TemplateNeighbourhood $neighbourhood;

	/** @var array<string, OpenedForms> */
	private array $memo = [];

	/** @var array<string, array<string, true>> memo key => the templates its answer read */
	private array $reads = [];

	/** @var list<array<string, true>> */
	private array $reading = [];

	/** @var array<string, array<string, list<string>>> */
	private array $origins = [];

	public function __construct(
		FormMacroCollector $collector,
		FormShapeCache $cache,
		?TemplateEdgeIndex $edges = null,
		?TemplateNeighbourhood $neighbourhood = null
	)
	{
		$this->collector = $collector;
		$this->cache = $cache;
		$this->edges = $edges;
		$this->neighbourhood = $neighbourhood;
	}

	/**
	 * Every form scope of the template and every region outside them, each with the forms its references may read.
	 *
	 * @return list<Opening>
	 */
	public function openingsOf(string $template): array
	{
		$openings = [];
		foreach ($this->collector->sitesFor($template) as $site) {
			$openings[] = [
				'references' => $site->getReferences(),
				'site' => $site,
				'opened' => $this->ofSite($template, $site, []),
			];
		}

		foreach ($this->collector->regionsFor($template) as $region) {
			if ($region->getReferences() !== []) {
				$openings[] = [
					'references' => $region->getReferences(),
					'site' => null,
					'opened' => $this->ofRegion($template, $region->getBlock(), []),
				];
			}
		}

		return $openings;
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function ofSite(string $template, FormSite $site, array $visited): OpenedForms
	{
		$opened = new OpenedForms();
		$name = $site->getFormName();
		if ($name === null) {
			if ($site->isScope() || !$this->isOnlyValueAt($template, $site->getLine())) {
				$opened->addUnknown(OpenedForms::DYNAMIC_NAME, $template);
			} else {
				$opened->add(OpenedForm::ofValue($template, $site->getLine()));
			}

			return $opened;
		}

		if (!$site->isScope()) {
			$opened->add(new OpenedForm($template, $name));
			if ($this->neighbourhood !== null && $this->neighbourhood->possibleAncestors($template) !== []) {
				$opened->add(OpenedForm::ofPossibleRenderers($template, $name));
			}

			return $opened;
		}

		$around = $this->ofRegion($template, $site->getScopeBlock(), $visited);
		foreach ($around->getForms() as $form) {
			$opened->add($form->below(ComponentPath::split($name)));
		}

		if ($around->getUnknown() !== [] || $opened->isEmpty()) {
			$opened->add(new OpenedForm($template, $name));
		}

		if ($around->isChosenAtRuntime()) {
			$opened->chooseAtRuntime();
		}

		return $opened;
	}

	/** What a value is, is known per line. */
	private function isOnlyValueAt(string $template, int $line): bool
	{
		$values = 0;
		foreach ($this->collector->sitesFor($template) as $site) {
			$values += $site->getFormName() === null && $site->getLine() === $line ? 1 : 0;
		}

		return $values === 1;
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function ofRegion(string $template, ?string $block, array $visited): OpenedForms
	{
		$key = $template . "\0" . ($block === null ? '' : '#' . $block);
		if (isset($visited[$key])) {
			$opened = new OpenedForms();
			$opened->cut();

			return $opened;
		}

		if (isset($this->memo[$key])) {
			foreach (array_keys($this->reads[$key]) as $read) {
				$this->read($read);
			}

			return $this->memo[$key];
		}

		$visited[$key] = true;
		$this->reading[] = [];
		$this->read($template);
		$opened = $block === null
			? $this->ofTemplate($template, $visited)
			: $this->ofBlock($template, $block, $visited);
		if ($opened->isEmpty() && !$opened->isCut()) {
			$opened->addUnknown(OpenedForms::NO_CALL, $template);
		}

		$reads = array_pop($this->reading) ?? [];
		foreach (array_keys($reads) as $read) {
			$this->read($read);
		}

		if (!$opened->isCut()) {
			$this->memo[$key] = $opened;
			$this->reads[$key] = $reads;
		}

		return $opened;
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function ofTemplate(string $template, array $visited): OpenedForms
	{
		$opened = new OpenedForms();
		$edges = $this->edges === null ? [] : $this->edges->incomingEdges($template);
		if ($edges === []) {
			$opened->addUnknown(OpenedForms::NO_RENDERER, $template);
		}

		$includers = [];
		foreach ($edges as $edge) {
			$site = $edge['site'];
			if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
				$opened->addUnknown(OpenedForms::NO_FORM, $template);
			} elseif ($site->getProvided() !== null) {
				$opened->addUnknown(OpenedForms::OF_LIBRARY, $template);
			} elseif (in_array($site->getTag(), self::LAYOUT_TAGS, true)) {
				$around = $this->ofRegion($edge['includer'], null, $visited);
				$opened->merge($site->isPossible() ? $around->asPossible() : $around);
			} elseif ($site->isPossible()) {
				$possibly = new OpenedForms();
				$this->place(
					$edge['includer'],
					static fn (IncludeTarget $computed): bool => $computed->getKind() === IncludeTarget::KIND_DYNAMIC
						&& $computed->getBlock() === $site->getBlock()
						&& $computed->getLatteLine() === $site->getLatteLine()
						&& $computed->getRawTarget() === $site->getRawTarget(),
					$possibly,
					$visited,
				);
				$opened->merge($possibly->asPossible());
			} else {
				$includers[$edge['includer']] = true;
			}
		}

		foreach (array_keys($includers) as $includer) {
			$this->place(
				$includer,
				static fn (IncludeTarget $site): bool => $site->getResolvedPath() === $template
					&& $site->getBlock() === null,
				$opened,
				$visited,
			);
		}

		return $opened;
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function ofBlock(string $template, string $block, array $visited): OpenedForms
	{
		$opened = new OpenedForms();
		$layouts = $this->layoutsAbove($template);
		foreach ([$template, ...$layouts] as $file) {
			foreach ($this->outletsOf($file) as [$holder, $outlet]) {
				if ($outlet->getKind() !== FormOutlet::KIND_BLOCK || $outlet->getBlock() !== $block) {
					continue;
				}

				// A template with a layout renders its own body nowhere, only the blocks the layout places.
				if (
					$file === $template
					&& $layouts !== []
					&& $holder instanceof FormRegion
					&& $holder->getBlock() === null
				) {
					continue;
				}

				$this->read($file);
				$opened->merge($this->around($file, $holder, $visited), $file, $outlet);
			}
		}

		$callers = $this->callersOf($template, $block);
		foreach ($callers as $caller) {
			$this->place(
				$caller,
				static fn (IncludeTarget $site): bool => $site->getKind() === IncludeTarget::KIND_STATIC_BLOCK
					&& $site->getRawTarget() === $block,
				$opened,
				$visited,
			);
		}

		foreach ($this->neighbourhood === null ? [] : $this->neighbourhood->members($template) as $member) {
			$this->place(
				$member,
				fn (IncludeTarget $site): bool => $site->getBlock() === $block
					&& $this->blockComesFrom($template, $block, $site->getResolvedPath()),
				$opened,
				$visited,
			);
		}

		if (!$opened->isEmpty()) {
			return $opened;
		}

		foreach ($callers as $caller) {
			$this->place(
				$caller,
				static fn (IncludeTarget $site): bool => $site->getKind() === IncludeTarget::KIND_DYNAMIC
					&& $site->getTag() === 'include'
					&& self::mayName($site->getRawTarget(), $block),
				$opened,
				$visited,
			);
		}

		if ($opened->getForms() !== []) {
			$opened->chooseAtRuntime();
		}

		if (!$opened->isEmpty()) {
			return $opened;
		}

		foreach ($this->outletsOf($template) as [$holder, $outlet]) {
			if (
				$holder instanceof FormSite
				&& $outlet->getKind() === FormOutlet::KIND_DEFINE
				&& $outlet->getBlock() === $block
			) {
				$opened->merge($this->around($template, $holder, $visited), $template, $outlet);
			}
		}

		return $opened;
	}

	/**
	 * Adds the forms open at the includes of the file that match.
	 *
	 * @param callable(IncludeTarget): bool $matches
	 * @param array<string, true> $visited
	 */
	private function place(string $file, callable $matches, OpenedForms $opened, array $visited): void
	{
		if ($this->edges === null) {
			return; // @codeCoverageIgnore without the edges no template is known to include another
		}

		$sites = $this->edges->isOutside($file)
			? $this->edges->outsideSites($file)
			: $this->edges->outgoingSites($file);
		$orders = [];
		$wanted = [];
		foreach ($sites as $site) {
			if (!FormOutlet::isInclude($site->getTag())) {
				continue;
			}

			$line = $site->getLatteLine();
			$order = $orders[$line] ?? 0;
			$orders[$line] = $order + 1;
			if ($matches($site)) {
				$wanted[$line . ':' . $order] = true;
			}
		}

		if ($wanted === []) {
			return;
		}

		$this->read($file);
		foreach ($this->outletsOf($file) as [$holder, $outlet]) {
			$place = $outlet->getLine() . ':' . $outlet->getOrder();
			if ($outlet->getKind() !== FormOutlet::KIND_INCLUDE || !isset($wanted[$place])) {
				continue;
			}

			unset($wanted[$place]);
			$opened->merge($this->around($file, $holder, $visited), $file, $outlet);
		}

		if ($wanted !== []) {
			$opened->addUnknown(OpenedForms::DYNAMIC_NAME, $file);
		}
	}

	/**
	 * @param FormSite|FormRegion $holder
	 * @param array<string, true> $visited
	 */
	private function around(string $template, object $holder, array $visited): OpenedForms
	{
		return $holder instanceof FormSite
			? $this->ofSite($template, $holder, $visited)
			: $this->ofRegion($template, $holder->getBlock(), $visited);
	}

	/**
	 * @return list<array{FormSite|FormRegion, FormOutlet}>
	 */
	private function outletsOf(string $template): array
	{
		$outlets = [];
		foreach ([...$this->collector->sitesFor($template), ...$this->collector->regionsFor($template)] as $holder) {
			foreach ($holder->getOutlets() as $outlet) {
				$outlets[] = [$holder, $outlet];
			}
		}

		return $outlets;
	}

	/**
	 * The templates whose `{include block}` may render the block of this template: a template with a block of its own of
	 * the name renders that one, unless this template extends it.
	 *
	 * @return list<string>
	 */
	private function callersOf(string $template, string $block): array
	{
		if ($this->edges === null || $this->neighbourhood === null) {
			return [];
		}

		$layouts = $this->layoutsAbove($template);
		$callers = [];
		foreach ($this->neighbourhood->members($template) as $member) {
			$this->origins[$member] ??= $this->edges->reachableBlockOrigins($member);
			$origins = $this->origins[$member][$block] ?? [];
			if (
				in_array($template, $origins, true)
				&& ($member === $template || !in_array($member, $origins, true) || in_array($member, $layouts, true))
			) {
				$callers[] = $member;
			}
		}

		return $callers;
	}

	private function blockComesFrom(string $template, string $block, ?string $file): bool
	{
		return $file !== null
			&& $this->edges !== null
			&& in_array($template, $this->edges->fileBlockOrigins($file)['origins'][$block] ?? [], true);
	}

	/**
	 * @return list<string> the layouts of the template, transitively
	 */
	private function layoutsAbove(string $template): array
	{
		if ($this->edges === null) {
			return [];
		}

		$layouts = [];
		$queue = [$template];
		while ($queue !== []) {
			$current = array_pop($queue);
			$above = $this->edges->autoLayoutAncestors($current);
			foreach ($this->edges->outgoingSites($current) as $site) {
				$path = $site->getResolvedPath();
				if ($path !== null && in_array($site->getTag(), self::LAYOUT_TAGS, true)) {
					$above[] = $path;
				}
			}

			foreach ($above as $layout) {
				if ($layout !== $template && !isset($layouts[$layout])) {
					$layouts[$layout] = true;
					$queue[] = $layout;
				}
			}
		}

		return array_map('strval', array_keys($layouts));
	}

	/**
	 * Whether an include target written with values in it can name the block.
	 */
	private static function mayName(string $target, string $block): bool
	{
		if (strpos($target, '(') !== false) {
			return true;
		}

		$pieces = preg_split(self::VALUE_PATTERN, ltrim(trim($target, '\'"'), '#'));
		if ($pieces === false) {
			return true; // @codeCoverageIgnore the pattern compiles
		}

		$quoted = array_map(static fn (string $piece): string => preg_quote($piece, '~'), $pieces);

		return preg_match('~^' . implode('.*', $quoted) . '$~Ds', $block) === 1;
	}

	/**
	 * Notes that the answer being computed, and the caller's, depend on the template's content.
	 */
	private function read(string $template): void
	{
		foreach (array_keys($this->reading) as $level) {
			$this->reading[$level][$template] = true;
		}

		$file = $this->collector->fileOf($template);
		if ($file !== null) {
			$this->cache->recorder()->record($file);
		}
	}

}
