<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use Nette\Forms\Container;
use function count;

final class Helper
{

	public static function fill(Container $container): void
	{
		$container->addText('helped'); // Helper::fill() handed unnamed by render()
	}

	public function read(Container $container): int
	{
		return count($container->getControls());
	}

}
