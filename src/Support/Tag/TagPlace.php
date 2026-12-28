<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * A tag and the declarations whose docblock it is read in.
 */
final class TagPlace
{

	public const OnClass = 1;

	public const OnMethod = 2;

	private string $tag;

	private int $declarations;

	private string $reason;

	private bool $repeatable;

	/**
	 * @param int $declarations OnClass, OnMethod or both
	 * @param string $reason why it has no effect anywhere else
	 * @param bool $repeatable whether each occurrence in one docblock is in effect
	 */
	public function __construct(string $tag, int $declarations, string $reason, bool $repeatable = false)
	{
		$this->tag = $tag;
		$this->declarations = $declarations;
		$this->reason = $reason;
		$this->repeatable = $repeatable;
	}

	public function getTag(): string
	{
		return $this->tag;
	}

	/**
	 * @param self::OnClass|self::OnMethod $declaration
	 */
	public function allows(int $declaration): bool
	{
		return ($this->declarations & $declaration) !== 0;
	}

	public function getReason(): string
	{
		return $this->reason;
	}

	public function isRepeatable(): bool
	{
		return $this->repeatable;
	}

}
