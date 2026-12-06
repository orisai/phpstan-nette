<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Generator;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Traversable;

/**
 * @phpstan-type Tree array<string, IComponent|Tree>
 */
final class ElementsOfCollections
{

	/**
	 * @param array<IComponent> $components
	 */
	public function element(array $components): void
	{
		$components[0]->setParent(null);
	}

	/**
	 * @param iterable<IContainer> $containers
	 */
	public function iterated(iterable $containers): void
	{
		foreach ($containers as $container) {
			unset($container['form']);
		}
	}

	/**
	 * @param array<IComponent> $components
	 */
	public function mapped(array $components): void
	{
		array_map(static function ($component) {
			$component->setParent(null);

			return $component;
		}, $components);
	}

	/**
	 * @param array<IComponent> $components
	 */
	public function walked(array $components): void
	{
		array_walk($components, static function ($component): void {
			$component->setParent(null);
		});
	}

	/**
	 * @param list<IContainer> $containers
	 */
	public function destructured(array $containers): void
	{
		[$first] = $containers;
		$first->offsetUnset('form');
	}

	/**
	 * @param non-empty-list<IContainer> $containers
	 */
	public function popped(array $containers): void
	{
		$last = array_pop($containers);
		unset($last['form']);
	}

	/**
	 * @param non-empty-array<IContainer> $containers
	 */
	public function current(array $containers): void
	{
		$current = reset($containers);
		unset($current['form']);
	}

	/**
	 * @return Generator<int, IContainer>
	 */
	public function generate(IContainer $container): Generator
	{
		yield $container;
	}

	public function generated(IContainer $container): void
	{
		foreach ($this->generate($container) as $generated) {
			unset($generated['form']);
		}
	}

	/**
	 * @param Traversable<IContainer> $containers
	 */
	public function traversed(Traversable $containers): void
	{
		foreach ($containers as $container) {
			$container->removeComponent($container['form']);
		}
	}

	/**
	 * @param Tree $tree
	 */
	public function aliasTree(array $tree): void
	{
		$tree['a']->setParent(null);
	}

	/**
	 * @param __recursive<array<string, IContainer|__recursion>> $tree
	 */
	public function recursiveTree(array $tree): void
	{
		foreach ($tree as $node) {
			unset($node['form']);
		}
	}

}
