<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\AliasProfile;

use function OriPhpstan\Nette\Component\Testing\dumpComponentAdds;

final class AliasDump
{

	public function dump(): void
	{
		dumpComponentAdds(AliasedControl::class, 'outside');
		dumpComponentAdds(ControlAlias::class, 'outside');
		dumpComponentAdds(MissingAlias::class, 'outside');
	}

}
