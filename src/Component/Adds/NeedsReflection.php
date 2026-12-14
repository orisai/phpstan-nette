<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use RuntimeException;

/** A fact the end of the run cannot judge from what its worker resolved, judged by reflection instead. */
final class NeedsReflection extends RuntimeException
{

}
