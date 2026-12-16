<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * A tag value that is one word.
 */
final class TextValue implements TagValue
{

	private string $text;

	public function __construct(string $text)
	{
		$this->text = $text;
	}

	public function getText(): string
	{
		return $this->text;
	}

	public function equals(TagValue $other): bool
	{
		return $other instanceof self && $other->text === $this->text;
	}

	public function describe(): string
	{
		return $this->text;
	}

}
