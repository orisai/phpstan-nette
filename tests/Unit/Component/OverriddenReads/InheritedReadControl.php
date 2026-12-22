<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

final class InheritedReadControl extends OwnReadControl
{

	public function render(): void
	{
		$this['nope']->getName();
		$this['later']->getName();
		$this['grid']->getName();
	}

	public function handleAdd(): void
	{
		$this->addComponent(new InnerControl(), 'later');
	}

}
