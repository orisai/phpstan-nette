<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;

final class AttachingControl extends Control
{

	public function attachTo(IContainer $parent): void
	{
		$parent->addComponent($this, 'attached');
	}

	public function describe(): string
	{
		return 'control';
	}

}
