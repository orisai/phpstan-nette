<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use ArrayIterator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;

final class CollectionsOfComponents
{

	/**
	 * @param array<IComponent> $components
	 * @param list<Control> $controls
	 * @param array{form: Form} $shape
	 * @param array<string, array<IComponent>> $nested
	 * @param __recursive<array<string, string|__recursion>> $data
	 * @param __recursive<array<string, IComponent|__recursion>> $tree
	 * @param ArrayIterator<int, IComponent> $iterator
	 */
	public function drop(
		array $components,
		array $controls,
		array $shape,
		array $nested,
		array $data,
		array $tree,
		ArrayIterator $iterator
	): void
	{
		unset($components[0], $controls[0], $shape['form'], $nested['a']['b'], $data['a'], $tree['a'], $iterator[0]);
		foreach ($data as $leaf) {
			unset($leaf['form']);
		}
	}

}
