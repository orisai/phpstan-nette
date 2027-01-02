<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

/**
 * @phpstan-type Provided array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null}
 */
final class IncludeTarget
{

	public const KIND_STATIC_FILE = 'file';

	public const KIND_STATIC_BLOCK = 'block';

	/** The next block of the name of the enclosing one: `{include parent}`. */
	public const KIND_PARENT_BLOCK = 'parentBlock';

	public const KIND_DYNAMIC = 'dynamic';

	/** What `{include}` renders by the block it is in. */
	public const ENCLOSING_WORDS = ['parent', 'this'];

	/**
	 * A PHP-side discovery edge: incoming-only, its includer a renderer class name rather than a template path,
	 * with no variables; never produced by `.latte` extraction.
	 */
	public const KIND_DISCOVERY = 'discovery';

	public const TAG_DISCOVERY = 'discovery';

	private string $tag;

	private string $kind;

	private string $rawTarget;

	private ?string $resolvedPath;

	private string $argsSource;

	private int $latteLine;

	private ?string $block;

	/** @var Provided|null */
	private ?array $provided;

	/** @var list<string> */
	private array $patterns;

	private bool $possible;

	/**
	 * @param list<string> $patterns the paths a file target known at runtime only may name, as of PathPattern
	 * @param bool $possible whether the site only may name the target, by one of its patterns
	 * @param Provided|null $provided what the site passes, typed by a model of the code including the target instead of
	 *        its arguments
	 */
	public function __construct(
		string $tag,
		string $kind,
		string $rawTarget,
		?string $resolvedPath,
		string $argsSource,
		int $latteLine,
		?string $block = null,
		?array $provided = null,
		array $patterns = [],
		bool $possible = false
	)
	{
		$this->tag = $tag;
		$this->kind = $kind;
		$this->rawTarget = $rawTarget;
		$this->resolvedPath = $resolvedPath;
		$this->argsSource = $argsSource;
		$this->latteLine = $latteLine;
		$this->block = $block;
		$this->provided = $provided;
		$this->patterns = $patterns;
		$this->possible = $possible;
	}

	/**
	 * @param string|null $block the enclosing block, null for one of a name known only at runtime
	 */
	public static function ofEnclosingBlock(
		string $tag,
		string $word,
		?string $block,
		string $argsSource,
		int $latteLine
	): self
	{
		$kind = $word === 'parent' ? self::KIND_PARENT_BLOCK : self::KIND_STATIC_BLOCK;

		return new self(
			$tag,
			$block === null ? self::KIND_DYNAMIC : $kind,
			$block ?? $word,
			null,
			$argsSource,
			$latteLine,
		);
	}

	/**
	 * @param array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool} $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(
			$data['tag'],
			$data['kind'],
			$data['rawTarget'],
			$data['resolvedPath'],
			$data['argsSource'],
			$data['latteLine'],
			$data['block'],
			null,
			$data['patterns'],
			$data['possible'],
		);
	}

	public function getTag(): string
	{
		return $this->tag;
	}

	public function getKind(): string
	{
		return $this->kind;
	}

	public function getRawTarget(): string
	{
		return $this->rawTarget;
	}

	public function getResolvedPath(): ?string
	{
		return $this->resolvedPath;
	}

	public function getArgsSource(): string
	{
		return $this->argsSource;
	}

	public function getLatteLine(): int
	{
		return $this->latteLine;
	}

	/**
	 * @return string|null the block of the target file `{include block from file}` renders
	 */
	public function getBlock(): ?string
	{
		return $this->block;
	}

	/**
	 * @return Provided|null
	 */
	public function getProvided(): ?array
	{
		return $this->provided;
	}

	/**
	 * @return list<string>
	 */
	public function getPatterns(): array
	{
		return $this->patterns;
	}

	public function isPossible(): bool
	{
		return $this->possible;
	}

	/**
	 * The site as an edge to a template it may name.
	 */
	public function possiblyTo(string $path): self
	{
		return new self(
			$this->tag,
			self::KIND_STATIC_FILE,
			$this->rawTarget,
			$path,
			$this->argsSource,
			$this->latteLine,
			$this->block,
			null,
			$this->patterns,
			true,
		);
	}

	/**
	 * The site with its target known.
	 */
	public function resolvedTo(string $path): self
	{
		return new self(
			$this->tag,
			self::KIND_STATIC_FILE,
			$this->rawTarget,
			$path,
			$this->argsSource,
			$this->latteLine,
			$this->block,
			null,
			$this->patterns,
		);
	}

	/**
	 * @return array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}
	 */
	public function toArray(): array
	{
		return [
			'tag' => $this->tag,
			'kind' => $this->kind,
			'rawTarget' => $this->rawTarget,
			'resolvedPath' => $this->resolvedPath,
			'argsSource' => $this->argsSource,
			'latteLine' => $this->latteLine,
			'block' => $this->block,
			'patterns' => $this->patterns,
			'possible' => $this->possible,
		];
	}

}
