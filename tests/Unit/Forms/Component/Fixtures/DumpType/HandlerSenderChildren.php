<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class HandlerSenderLeaf extends Control
{

}

final class HandlerSenderOtherLeaf extends Control
{

}

class HandlerSenderGrid extends Control
{

	protected function createComponentFilter(): Control
	{
		return new HandlerSenderOtherLeaf();
	}

}

// A handler's parameter is the object the handler was registered on, read as that object's path from `$this`: the
// component the factory creates, a child read by literal names, `$this` itself. A parameter written in the handler, or of
// a method the class calls directly, is what PHPStan types it.
final class HandlerSenderChildren extends Control
{

	public function __construct()
	{
		$this->onAnchor[] = [$this, 'selfAnchored'];
		$this['plain']->onAnchor[] = [$this, 'plainAnchored'];
		$this['grid']->onAnchor[] = [$this, 'reassigned'];
	}

	protected function createComponentGrid(): Control
	{
		$grid = new HandlerSenderGrid();
		$grid->onAnchor[] = [$this, 'gridAnchored'];

		return $grid;
	}

	protected function createComponentPlain(): Control
	{
		return new HandlerSenderLeaf();
	}

	protected function createComponentFilter(): Control
	{
		return new HandlerSenderLeaf();
	}

	public function gridAnchored(Control $grid): void
	{
		dumpType($grid['filter']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\HandlerSenderOtherLeaf
	}

	public function selfAnchored(Control $control): void
	{
		dumpType($control['filter']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\HandlerSenderLeaf
	}

	public function plainAnchored(Control $plain): void
	{
		dumpType($plain); // => Nette\Application\UI\Control
	}

	public function reassigned(Control $grid): void
	{
		$grid = $this;
		dumpType($grid['filter']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\HandlerSenderLeaf
	}

	public function calledDirectly(Control $grid): void
	{
		dumpType($grid['filter']); // => mixed~null
	}

	public function call(): void
	{
		$this->calledDirectly($this['plain']);
	}

}
