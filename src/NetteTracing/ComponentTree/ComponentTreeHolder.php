<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Nette\Tracing\Compose\DomainState;

// A domain state carrying the component tree of its path (ComponentTreeModel), joined with it.
interface ComponentTreeHolder extends DomainState
{

	public function getComponentTree(): ComponentTreeState;

	public function withComponentTree(ComponentTreeState $tree): self;

}
