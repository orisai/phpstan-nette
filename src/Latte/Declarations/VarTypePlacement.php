<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

/** One mid-file {varType} tag with the construct that immediately follows it, resolved at the Latte token level. */
final class VarTypePlacement
{

	public const ANCHOR_ASSIGN = 'assign';

	public const ANCHOR_FOREACH = 'foreach';

	public const ANCHOR_CAPTURE = 'capture';

	private string $name;

	private string $type;

	private int $line;

	/** @var self::ANCHOR_*|null */
	private ?string $anchorKind;

	private ?int $anchorLine;

	private string $anchorLabel;

	/** @var list<string>|null */
	private ?array $boundVariables;

	private int $runSize;

	private bool $neverAssigned;

	private bool $knownBeforeTag;

	private bool $insideBlockBody;

	/**
	 * @param self::ANCHOR_*|null $anchorKind
	 * @param list<string>|null $boundVariables
	 */
	public function __construct(
		string $name,
		string $type,
		int $line,
		?string $anchorKind,
		?int $anchorLine,
		string $anchorLabel,
		?array $boundVariables,
		int $runSize,
		bool $neverAssigned,
		bool $knownBeforeTag,
		bool $insideBlockBody
	)
	{
		$this->name = $name;
		$this->type = $type;
		$this->line = $line;
		$this->anchorKind = $anchorKind;
		$this->anchorLine = $anchorLine;
		$this->anchorLabel = $anchorLabel;
		$this->boundVariables = $boundVariables;
		$this->runSize = $runSize;
		$this->neverAssigned = $neverAssigned;
		$this->knownBeforeTag = $knownBeforeTag;
		$this->insideBlockBody = $insideBlockBody;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getType(): string
	{
		return $this->type;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	/**
	 * @return self::ANCHOR_*|null
	 */
	public function getAnchorKind(): ?string
	{
		return $this->anchorKind;
	}

	public function getAnchorLine(): ?int
	{
		return $this->anchorLine;
	}

	/** Description of what follows the tag ("{if}", "an output tag", "the end of the template"), also with an anchor. */
	public function getAnchorLabel(): string
	{
		return $this->anchorLabel;
	}

	/**
	 * @return list<string>|null null for an anchor binding variables the scanner cannot resolve (a {do}/{php} body): accepted, never name-checked
	 */
	public function getBoundVariables(): ?array
	{
		return $this->boundVariables;
	}

	/** How many {varType} tags share this anchor. */
	public function getRunSize(): int
	{
		return $this->runSize;
	}

	/** Whether the tag has no anchor and nothing in the template binds its variable; false when unknown. */
	public function isNeverAssigned(): bool
	{
		return $this->neverAssigned;
	}

	/** Whether the anchor is not a foreach and the mismatched name is bound earlier in the template. */
	public function isKnownBeforeTag(): bool
	{
		return $this->knownBeforeTag;
	}

	/** Whether the tag sits inside a named {block}/{define}/{snippet}/{snippetArea} body, compiled to its own method. */
	public function isInsideBlockBody(): bool
	{
		return $this->insideBlockBody;
	}

}
