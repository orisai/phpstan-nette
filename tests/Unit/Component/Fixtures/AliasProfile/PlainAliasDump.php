<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\AliasProfile;

use function OriPhpstan\Nette\Component\Testing\dumpComponentAdds;

final class PlainAliasDump
{

	public function dump(): void
	{
		dumpComponentAdds(PlainAlias::class, 'outside');
	}

}
