<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug;

use function OriPhpstan\Trace\Testing\dumpTrace;

$panel = new Panel();
$panel->addComponent(new Panel(), 'body');
dumpTrace($panel);

function namedPanel(string $name): void
{
	$panel = new Panel();
	$panel->addComponent(new Panel(), $name);
	dumpTrace($panel);
}
