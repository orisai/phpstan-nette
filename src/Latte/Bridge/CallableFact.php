<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function ksort;
use function sort;
use function strcmp;
use function usort;
use const SORT_STRING;

/**
 * @phpstan-type Variant array{kind: CallableFact::KIND_*, target: string, contentAware: bool, body: string, renderers: list<string>}
 * @phpstan-type CallableShape array{name: string, kind: CallableFact::KIND_*, target: string, contentAware: bool, certainty: Certainty::*, sites: list<array{file: string, line: int}>, body?: string, renderers?: list<string>, variants?: list<mixed>}
 */
final class CallableFact
{

	public const KIND_STATIC = 'static';

	public const KIND_INSTANCE = 'instance';

	public const KIND_FUNCTION = 'function';

	public const KIND_STUB = 'stub';

	public const KIND_UNTYPED = 'untyped';

	public const OPEN_DYNAMIC_NAME = 'dynamic name';

	public const OPEN_LOADER = 'filter loader';

	/** Template variables passed in an array whose keys the trace cannot read (`setParameters($array)`). */
	public const OPEN_PARAMETERS = 'parameters array';

	public const OPEN_UNREADABLE = 'unreadable registration';

	/** A file included where a local holds the template object: what the file does to it is not traced. */
	public const OPEN_INCLUDE = 'include';

	/** The template object handed to code the trace does not read: a call it cannot resolve, a body it cannot read. */
	public const OPEN_UNREAD_CALL = 'unread call';

	/** The template object stored where the trace does not follow it: a property, an array, an untracked local. */
	public const OPEN_STORED = 'stored';

	/** The renderer holding its template handed to code the trace does not read. */
	public const OPEN_RENDERER_UNREAD_CALL = 'renderer in unread call';

	/** The renderer holding its template stored where the trace does not follow it. */
	public const OPEN_RENDERER_STORED = 'renderer stored';

	/** The renderer's template property given an object the trace does not follow. */
	public const OPEN_REPLACED = 'replaced';

	/**
	 * A template object whose creation the trace cannot attribute: a createTemplate() on a receiver it cannot type, a
	 * template a parameter or an unread call hands over.
	 */
	public const OPEN_UNATTRIBUTED = 'unattributed';

	/** The template class declaring the variables is unknown to PHPStan's reflection (the opening's method names it). */
	public const OPEN_UNLOADABLE_TEMPLATE_CLASS = 'unloadable template class';

	private string $name;

	/** @var self::KIND_* */
	private string $kind;

	private string $target;

	private bool $contentAware;

	/** @var Certainty::* */
	private string $certainty;

	/** @var list<array{file: string, line: int}> */
	private array $sites;

	private string $body;

	/** @var list<string> */
	private array $renderers;

	/** @var list<Variant> */
	private array $variants;

	/**
	 * @param self::KIND_* $kind
	 * @param Certainty::* $certainty
	 * @param list<array{file: string, line: int}> $sites
	 * @param list<string> $renderers
	 * @param list<Variant> $variants
	 */
	public function __construct(
		string $name,
		string $kind,
		string $target,
		bool $contentAware,
		string $certainty,
		array $sites,
		string $body = '',
		array $renderers = [],
		array $variants = []
	)
	{
		$this->name = $name;
		$this->kind = $kind;
		$this->target = $target;
		$this->contentAware = $contentAware;
		$this->certainty = $certainty;
		$this->body = $body;
		$this->renderers = $renderers;
		$this->variants = $variants;
		$this->sites = self::ordered($sites);
	}

	/**
	 * @param CallableShape $data
	 */
	public static function fromArray(array $data): self
	{
		/** @var list<Variant> $variants */
		$variants = $data['variants'] ?? [];

		return new self(
			$data['name'],
			$data['kind'],
			$data['target'],
			$data['contentAware'],
			$data['certainty'],
			$data['sites'],
			$data['body'] ?? '',
			$data['renderers'] ?? [],
			$variants,
		);
	}

	/**
	 * @param list<array{file: string, line: int}> $sites
	 * @return list<array{file: string, line: int}>
	 */
	private static function ordered(array $sites): array
	{
		if (count($sites) < 2) {
			return $sites;
		}

		$unique = [];
		foreach ($sites as $site) {
			$unique[$site['file'] . "\0" . $site['line']] = $site;
		}

		$sites = array_values($unique);
		usort($sites, static function (array $a, array $b): int {
			$byFile = strcmp($a['file'], $b['file']);

			return $byFile !== 0 ? $byFile : $a['line'] <=> $b['line'];
		});

		return $sites;
	}

	public function getName(): string
	{
		return $this->name;
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getTarget(): string
	{
		return $this->target;
	}

	public function isContentAware(): bool
	{
		return $this->contentAware;
	}

	/**
	 * @return Certainty::*
	 */
	public function getCertainty(): string
	{
		return $this->certainty;
	}

	/**
	 * @return list<array{file: string, line: int}>
	 */
	public function getSites(): array
	{
		return $this->sites;
	}

	/**
	 * @return list<Variant> the callables a name is registered with when they differ between the ways registering it,
	 *   each with its renderers; empty when every way registers the fact's own callable
	 */
	public function getVariants(): array
	{
		return $this->variants;
	}

	/**
	 * @param Certainty::* $certainty
	 */
	public function withCertainty(string $certainty): self
	{
		if ($certainty === $this->certainty) {
			return $this;
		}

		$fact = clone $this;
		$fact->certainty = $certainty;

		return $fact;
	}

	/**
	 * @param list<array{file: string, line: int}> $sites
	 */
	public function withSites(array $sites): self
	{
		$fact = clone $this;
		$fact->sites = self::ordered($sites);

		return $fact;
	}

	/**
	 * The fact as one renderer registers it: each callable of it names the renderer.
	 */
	public function renderedBy(string $renderer): self
	{
		$variants = [];
		foreach ($this->variants as $variant) {
			$variant['renderers'] = [$renderer];
			$variants[] = $variant;
		}

		$fact = clone $this;
		$fact->renderers = [$renderer];
		$fact->variants = $variants;

		return $fact;
	}

	/**
	 * Both facts as one: every distinct callable of the name is kept as a variant; a trait method two classes reach is
	 * one callable (identified by its declaration, `file:line`), under the first of their names.
	 */
	public function mergedWith(self $other): self
	{
		$merged = [];
		foreach (array_merge($this->ownVariants(), $other->ownVariants()) as $variant) {
			$key = self::identity($variant);
			if (!isset($merged[$key])) {
				$merged[$key] = $variant;

				continue;
			}

			$existing = $merged[$key];
			$existing['target'] = strcmp($variant['target'], $existing['target']) < 0
				? $variant['target']
				: $existing['target'];
			$renderers = array_values(array_unique(array_merge($existing['renderers'], $variant['renderers'])));
			sort($renderers, SORT_STRING);
			$existing['renderers'] = $renderers;
			$merged[$key] = $existing;
		}

		ksort($merged, SORT_STRING);
		$variants = array_values($merged);
		/** @var Certainty::* $certainty */
		$certainty = Certainty::join($this->certainty, $other->certainty);
		$only = count($variants) === 1 ? $variants[0] : null;
		$fact = clone $this;
		$fact->kind = $only === null ? self::KIND_UNTYPED : $only['kind'];
		$fact->target = $only === null ? '' : $only['target'];
		$fact->contentAware = $only !== null && $only['contentAware'];
		$fact->certainty = $certainty;
		$fact->body = $only === null ? '' : $only['body'];
		$fact->renderers = $only === null ? [] : $only['renderers'];
		$fact->variants = $only === null ? $variants : [];
		if ($this->sites !== $other->sites) {
			$fact->sites = self::ordered(array_merge($this->sites, $other->sites));
		}

		return $fact;
	}

	/**
	 * @return list<Variant>
	 */
	private function ownVariants(): array
	{
		return $this->variants !== []
			? $this->variants
			: [[
				'kind' => $this->kind,
				'target' => $this->target,
				'contentAware' => $this->contentAware,
				'body' => $this->body,
				'renderers' => $this->renderers,
			]];
	}

	/**
	 * @param Variant $variant
	 */
	private static function identity(array $variant): string
	{
		return $variant['kind'] . "\0" . ($variant['body'] !== '' ? $variant['body'] : $variant['target']) . "\0"
			. ($variant['contentAware'] ? '1' : '0');
	}

	/**
	 * @return CallableShape
	 */
	public function toArray(): array
	{
		$data = [
			'name' => $this->name,
			'kind' => $this->kind,
			'target' => $this->target,
			'contentAware' => $this->contentAware,
			'certainty' => $this->certainty,
			'sites' => $this->sites,
		];
		if ($this->body !== '') {
			$data['body'] = $this->body;
		}

		if ($this->renderers !== []) {
			$data['renderers'] = $this->renderers;
		}

		if ($this->variants !== []) {
			$data['variants'] = $this->variants;
		}

		return $data;
	}

}
