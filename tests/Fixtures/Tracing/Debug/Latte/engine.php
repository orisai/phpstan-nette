<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Latte;

use Latte\Engine;
use function OriPhpstan\Trace\Testing\dumpTrace;

$latte = new Engine();
$latte->addFilter('upper', 'strtoupper');
$latte->render(__DIR__ . '/show.latte', ['footer' => 'footer']);
dumpTrace($latte);

function engine(): void
{
	$latte = new Engine();
	$latte->addFunction('now', 'time');
	dumpTrace($latte);
}
