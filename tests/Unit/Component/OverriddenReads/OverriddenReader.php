<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;

final class OverriddenReader
{

	/**
	 * @param InheritedReadControl|InnerControl $either
	 */
	public function read(InheritedReadControl $control, $either, IContainer $container): void
	{
		$control['nope']->getName();
		$either['nope']->getName();
		$container->getComponent('nope');
		if (isset($control['nope'])) {
			$control['nope']->getName();
		}
	}

	public function anonymous(): void
	{
		$control = new class extends Control {

			/**
			 * @param mixed $name
			 */
			public function offsetGet($name): IComponent
			{
				return parent::getComponent((string) $name, false) ?? new InnerControl();
			}

		};
		$control['nope']->getName();
	}

	public function created(bool $flag): void
	{
		$control = new InheritedReadControl();
		$control['nope']->getName();
		$control['added'] = new InnerControl();
		$control['added']->getName();
	}

}
