<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\Prefixed;

use ArrayIterator;
use ArrayObject;

/**
 * @phpstan-extends PrefixedBase<ArrayIterator>
 * @extends PrefixedBase<ArrayObject>
 */
final class PrefixedLeaf extends PrefixedBase
{

}
