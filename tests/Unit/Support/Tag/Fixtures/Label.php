<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

use OriPhpstan\Nette\Support\Tag\TagValue;

final class Label implements TagValue
{

	private string $label;

	public function __construct(string $label)
	{
		$this->label = $label;
	}

	public function equals(TagValue $other): bool
	{
		return $other instanceof self && $other->label === $this->label;
	}

	public function describe(): string
	{
		return $this->label;
	}

}
