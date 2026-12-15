<?php declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\AliasProfile;

use function class_alias;

class_alias(AliasedControl::class, ControlAlias::class);
class_alias(AliasedPlain::class, PlainAlias::class);
class_alias('Tests\\OriPhpstan\\Nette\\Unit\\Component\\Fixtures\\AliasProfile\\Missing', MissingAlias::class);
