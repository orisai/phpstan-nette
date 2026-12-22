<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class PutBackChildControl extends Control
{

	public int $removed = 0;

	public function aRemovedChildIsPutBack(): void
	{
		$container = new Control();
		$child = new Control();
		$container->addComponent($child, 'child');
		$child->monitor(Control::class, null, static function () use ($container, $child): void {
			$container->removeComponent($child);
			$container->addComponent($child, 'child');
		});
		$container->removeComponent($child);
		$container->getComponent('child');
	}

	public function anUnsetChildIsPutBack(): void
	{
		$container = new Control();
		$child = new Control();
		$container->addComponent($child, 'child');
		$child->monitor(Control::class, null, static function () use ($container, $child): void {
			$container->removeComponent($child);
			$container->addComponent($child, 'child');
		});
		unset($container['child']);
		$container->getComponent('child');
	}

	public function aRemovedChildIsCounted(): void
	{
		$container = new Control();
		$child = new Control();
		$container->addComponent($child, 'child');
		$child->monitor(Control::class, null, function (): void {
			$this->removed++;
		});
		$container->removeComponent($child);
		$container->getComponent('child');
	}

}
