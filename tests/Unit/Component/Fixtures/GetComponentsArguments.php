<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures;

use Nette\ComponentModel\Container;
use Nette\Forms\Controls\TextInput;

final class GetComponentsArguments
{

	/**
	 * @param list<mixed> $arguments
	 * @return iterable<mixed>
	 */
	public static function run(Container $container, array $arguments): iterable
	{
		return $container->getComponents(...$arguments);
	}

	public function calls(Container $container, bool $deep, ?string $type): void
	{
		$container->getComponents();
		$container->getComponents(false);
		$container->getComponents(false, null);
		$container->getComponents(true);
		$container->getComponents(false, TextInput::class);
		$container->getComponents($deep);
		$container->getComponents(false, $type);
	}

}
