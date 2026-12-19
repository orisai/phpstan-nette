<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use function strtolower;

final class DiscoveryLegacyComputedControl extends FixtureLegacyPathControlBase
{

	public function __construct(string $name)
	{
		$this->file = strtolower($name);
	}

	public function render(): void
	{
		$this->createTemplate()->render();
	}

}
