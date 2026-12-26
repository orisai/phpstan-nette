<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths;

use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureLegacyPathControlBase;

class DiscoveryLegacyProtectedRenderControl extends FixtureLegacyPathControlBase
{

	protected function renderMe(): void
	{
		$this->createTemplate()->render();
	}

}
