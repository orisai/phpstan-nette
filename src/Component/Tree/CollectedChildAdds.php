<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use PHPStan\Node\CollectedDataNode;

// What first-party code may add to a child, judged from the collected data of the run by a rule running at its end.
interface CollectedChildAdds
{

	public function of(CollectedDataNode $node): ChildAdds;

}
