<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Fixtures\EdgeScope;

/**
 * @phpstan-type Item array{title: string, children: list<Item>}
 */
final class RecursiveAliasHolder
{

	/**
	 * @param list<Item> $items
	 * @param __recursive<array{title: string, children: list<__recursion>}> $tree
	 */
	public function take(array $items, array $tree): void
	{
	}

}
