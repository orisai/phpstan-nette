<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** Reads a child of a child a factory may give as OffsetOverridingControl. */
final class OffsetOverriddenOwner extends Control
{

	private OffsetOverriddenFactory $factory;

	public function __construct(OffsetOverriddenFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$this['child']['lazy']->getName();
		$this->getComponent('child-lazy')->getName();
	}

	protected function createComponentChild(): OffsetOverriddenControl
	{
		return $this->factory->create();
	}

}
