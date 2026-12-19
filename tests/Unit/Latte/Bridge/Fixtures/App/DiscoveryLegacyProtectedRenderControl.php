<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

class DiscoveryLegacyProtectedRenderControl extends FixtureLegacyPathControlBase
{

	protected function renderMe(): void
	{
		$this->createTemplate()->render();
	}

}
