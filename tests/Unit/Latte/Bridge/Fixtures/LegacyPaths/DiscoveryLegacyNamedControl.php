<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths;

use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureLegacyPathControlBase;

final class DiscoveryLegacyNamedControl extends FixtureLegacyPathControlBase
{

	/** @var string|null */
	protected $file = 'Shared';

	public function render(): void
	{
		$this->createTemplate()->render();
	}

}
