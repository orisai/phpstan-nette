<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Latte;

use function OriPhpstan\Trace\Testing\dumpTrace;

$unknown = new NoSuchClass();
dumpTrace($unknown);
