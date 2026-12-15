<?php declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\MissingAlias;

use Nette\Application\UI\Control;
use function class_alias;

class_alias('Tests\\OriPhpstan\\Nette\\Unit\\Component\\Fixtures\\MissingAlias\\Missing', MissingAliasControl::class);
if (false) {
	class MissingAliasControl extends Control
	{

	}
}
