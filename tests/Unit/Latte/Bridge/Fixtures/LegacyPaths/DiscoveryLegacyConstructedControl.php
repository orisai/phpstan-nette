<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths;

use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureLegacyPathControlBase;

final class DiscoveryLegacyConstructedControl extends FixtureLegacyPathControlBase
{

	/** @var string|null */
	protected $file = 'shared';

	public function __construct()
	{
		$this->file = 'built';
	}

	public function render(): void
	{
		$this->createTemplate()->render();
	}

}
