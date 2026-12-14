<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;

final class LazyReadFixture extends Control
{

	/** The factory a lazy read of a detached control runs attaches nothing, so the control stays detached. */
	public function aLazyReadOfADetachedControlLeavesItDetached(): void
	{
		$control = new LazyReadChildren();
		$control->getComponent('plain');
		$control->getPresenter();
	}

	/** The factory attaches the control it is read on when it is handed a parent. */
	public function aFactoryAttachingItsContainerAttachesIt(): void
	{
		$control = new LazyReadChildren();
		$control->setParentFrom = $this;
		$control->getComponent('attaching');
		$control->getPresenter();
	}

	/** The factory attaches the control it is read on on every path. */
	public function aFactoryAttachingItsContainerOnEveryPathAttachesIt(): void
	{
		$control = new LazyReadChildren();
		$control->getComponent('adopted');
		$control->getPresenter();
	}

	/** What the lazy read returns is attached to the container reading it. */
	public function theChildALazyReadCreatesIsAttached(): void
	{
		$child = $this->getComponent('child');
		$child->lookup(Control::class);
	}

	/** A read of a child held already runs no factory: the second read returns the same, attached child. */
	public function aHeldChildIsReadAgainWithoutItsFactory(): void
	{
		$this->getComponent('child');
		$this['child']->lookup(Control::class);
	}

	protected function createComponentChild(): Control
	{
		return new Control();
	}

}
