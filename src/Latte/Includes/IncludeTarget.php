<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

/**
 * @phpstan-type Provided array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null}
 */
final class IncludeTarget
{

	public const KIND_STATIC_FILE = 'file';

	public const KIND_STATIC_BLOCK = 'block';

	public const KIND_DYNAMIC = 'dynamic';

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

	/**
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
		?array $provided = null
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
	}

	/**
	 * @param array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null} $data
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
	 * @return array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null}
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
		];
	}

}
