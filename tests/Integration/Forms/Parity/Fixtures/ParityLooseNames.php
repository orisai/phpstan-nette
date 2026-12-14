<?php // phpcs:disable SlevomatCodingStandard.TypeHints.DeclareStrictTypes.DeclareStrictTypesMissing

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Nette\Forms\Container;

final class ParityLooseNames
{

	public static function addText(Container $container, int $name): void
	{
		$container->addText($name);
	}

}
