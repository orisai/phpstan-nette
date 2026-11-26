<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\CollectedChildAdds;
use PHPStan\Node\CollectedDataNode;

final class CollectedComponentAdds implements CollectedChildAdds
{

	private ComponentAdds $adds;

	private ComponentAddIndex $index;

	public function __construct(ComponentAdds $adds, ComponentAddIndex $index)
	{
		$this->adds = $adds;
		$this->index = $index;
	}

	public function of(CollectedDataNode $node): ChildAdds
	{
		return $this->adds->withFacts(new CollectedAddFacts($this->index, $node));
	}

}
