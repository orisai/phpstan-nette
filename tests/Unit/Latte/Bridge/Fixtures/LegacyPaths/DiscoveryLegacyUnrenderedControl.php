<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths;

final class DiscoveryLegacyUnrenderedControl extends DiscoveryLegacyProtectedRenderControl
{

	public function render(): void
	{
		echo '';
	}

}
