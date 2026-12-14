<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

/**
 * An abstract base presenter the mapping does not reverse-map, with no dispatch method and no setFile of its own.
 */
abstract class DiscoveryUnmappedAbstractEndpoint extends Presenter
{

}
