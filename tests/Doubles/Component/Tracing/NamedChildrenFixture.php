<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use function assert;

final class NamedChildrenFixture extends Control
{

	public bool $flag = false;

	/** offsetUnset() removes the child, and removeComponent() sets its parent to null. */
	public function anUnsetChildIsDetached(): void
	{
		$container = new Control();
		$child = new Control();
		$container['child'] = $child;
		unset($container['child']);
		$child->getPresenter();
	}

	/** The child read back by name is the one object the container holds, so removing it detaches that object. */
	public function aRemovedChildReadByNameIsDetached(): void
	{
		$child = new Control();
		$this['held'] = $child;
		$this->removeComponent($this['held']);
		$child->getPresenter();
	}

	/** The factory the unset's lazy read runs creates the child, which the unset removes again. */
	public function aChildItsFactoryCreatedIsDetachedByTheUnset(): void
	{
		$child = $this['made'];
		unset($this['made']);
		$child->getPresenter();
	}

	public function aChildUnsetOnSomePathsIsPossiblyDetached(): void
	{
		$container = new Control();
		$child = new Control();
		$container['child'] = $child;
		if ($this->flag) {
			unset($container['child']);
		}

		$child->getPresenter();
	}

	/** An unset of a child the container does not hold leaves the component attached elsewhere attached. */
	public function anUnsetOfAnotherNameKeepsTheChildAttached(): void
	{
		$container = new Control();
		$child = new Control();
		$container['child'] = $child;
		unset($container['other']);
		$child->getPresenter();
	}

	/** Iterating the children yields the components the container holds: each is attached, until it is removed. */
	public function iteratedChildrenAreTheHeldOnes(): void
	{
		$container = new Control();
		$container['a'] = new Control();
		$container['b'] = new Control();
		foreach ($container->getComponents() as $child) {
			assert($child instanceof Control);
			$child->getPresenter();
			$container->removeComponent($child);
			$child->getPresenter();
		}
	}

	/** A removed child is not iterated. */
	public function aRemovedChildIsNotIterated(): void
	{
		$container = new Control();
		$child = new Control();
		$container['a'] = $child;
		$container->removeComponent($child);
		foreach ($container->getComponents() as $iterated) {
			assert($iterated instanceof Control);
			$container->removeComponent($iterated);
			$iterated->getPresenter();
		}
	}

	protected function createComponentMade(): Control
	{
		return new Control();
	}

}
