<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use function in_array;

/**
 * A place of a form scope, or of a region outside every one, from which another template or a block is rendered with
 * the form open there.
 *
 * @phpstan-type FormOutletData array{kind: self::KIND_*, block: string|null, line: int, order: int, containerPath: list<string>, dynamicNames: list<array{int, string}>, guards: list<list<string>|null>}
 */
final class FormOutlet
{

	/** An `{include}`, `{includeblock}`, `{embed}` or `{sandbox}`, told by its line and its order among those of it. */
	public const KIND_INCLUDE = 'include';

	/** A `{block}` rendered where it is written. */
	public const KIND_BLOCK = 'block';

	/** A `{define}`, rendered only where it is called. */
	public const KIND_DEFINE = 'define';

	private const INCLUDE_TAGS = ['include', 'includeblock', 'embed', 'sandbox'];

	/** @var self::KIND_* */
	private string $kind;

	private ?string $block;

	private int $line;

	private int $order;

	/** @var list<string> */
	private array $containerPath;

	/** @var list<array{int, string}> */
	private array $dynamicNames;

	/** @var list<list<string>|null> */
	private array $guards;

	/**
	 * @param self::KIND_* $kind
	 * @param list<string> $containerPath
	 * @param list<array{int, string}> $dynamicNames
	 * @param list<list<string>|null> $guards
	 */
	public function __construct(
		string $kind,
		?string $block,
		int $line,
		int $order,
		array $containerPath,
		array $dynamicNames,
		array $guards
	)
	{
		$this->kind = $kind;
		$this->block = $block;
		$this->line = $line;
		$this->order = $order;
		$this->containerPath = $containerPath;
		$this->dynamicNames = $dynamicNames;
		$this->guards = $guards;
	}

	/**
	 * @param FormOutletData $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(
			$data['kind'],
			$data['block'],
			$data['line'],
			$data['order'],
			$data['containerPath'],
			$data['dynamicNames'],
			$data['guards'],
		);
	}

	/**
	 * @return FormOutletData
	 */
	public function toArray(): array
	{
		return [
			'kind' => $this->kind,
			'block' => $this->block,
			'line' => $this->line,
			'order' => $this->order,
			'containerPath' => $this->containerPath,
			'dynamicNames' => $this->dynamicNames,
			'guards' => $this->guards,
		];
	}

	/**
	 * Whether the tag renders another template or a block where it stands; a layout and an import do not.
	 */
	public static function isInclude(string $tag): bool
	{
		return in_array($tag, self::INCLUDE_TAGS, true);
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	/**
	 * The literal name of the block or define, null for an include.
	 */
	public function getBlock(): ?string
	{
		return $this->block;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	/**
	 * How many includes precede this one on its line.
	 */
	public function getOrder(): int
	{
		return $this->order;
	}

	/**
	 * @return list<string> the {formContainer} chain around the place, as of ControlReference::getContainerPath()
	 */
	public function getContainerPath(): array
	{
		return $this->containerPath;
	}

	/**
	 * @return list<array{int, string}> as of ControlReference::getDynamicNames()
	 */
	public function getDynamicNames(): array
	{
		return $this->dynamicNames;
	}

	/**
	 * @return list<list<string>|null> the components the existence checks around the place name, null for one that cannot be read
	 */
	public function getGuards(): array
	{
		return $this->guards;
	}

}
