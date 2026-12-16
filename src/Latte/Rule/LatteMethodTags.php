<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenderTag;
use OriPhpstan\Nette\Support\Tag\MethodTags;

final class LatteMethodTags implements MethodTags
{

	private bool $enabled;

	private GenericRenders $renders;

	public function __construct(bool $enabled, GenericRenders $renders)
	{
		$this->enabled = $enabled;
		$this->renders = $renders;
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function getMethodTags(): array
	{
		return [new GenericRenderTag($this->renders)];
	}

}
