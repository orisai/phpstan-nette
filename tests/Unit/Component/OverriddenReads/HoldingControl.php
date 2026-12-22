<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;

final class HoldingControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new InnerControl(), 'built');
	}

	protected function createComponentHeld(): InnerControl
	{
		return new InnerControl();
	}

}
