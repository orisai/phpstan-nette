<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events;

use OriPhpstan\Nette\Component\Tree\ChildAnswer;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;

final class CountingComponentChildren implements ComponentChildren
{

	public int $count = 0;

	private ComponentChildren $children;

	public function __construct(ComponentChildren $children)
	{
		$this->children = $children;
	}

	public function childOf(string $ownerClass, string $path): ?ChildAnswer
	{
		$this->count++;

		return $this->children->childOf($ownerClass, $path);
	}

	public function exactChildOf(string $ownerClass, string $path): ?ChildAnswer
	{
		$this->count++;

		return $this->children->exactChildOf($ownerClass, $path);
	}

}
