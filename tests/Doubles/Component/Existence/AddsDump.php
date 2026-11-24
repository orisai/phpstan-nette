<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use function OriPhpstan\Nette\Component\Testing\dumpComponentAdds;

final class AddsDump
{

	public function dump(string $name): void
	{
		dumpComponentAdds(OutsideAddedPresenter::class, 'outside');
		dumpComponentAdds(OutsideAddedPresenter::class, 'closure');
		dumpComponentAdds(OutsideAddedPresenter::class, 'object');
		dumpComponentAdds(OutsideAddedPresenter::class, 'control');
		dumpComponentAdds(OutsideAddedPresenter::class, 'either');
		dumpComponentAdds(OutsideAddedPresenter::class, 'data');
		dumpComponentAdds(OutsideAddedPresenter::class, $name);
		dumpComponentAdds(OutsideAdder::class, 'outside');
	}

}
