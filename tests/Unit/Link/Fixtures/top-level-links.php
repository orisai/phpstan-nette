<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ProbeControl;

$control = new ProbeControl();
$target = $argv[1];
$control->link((string) $target);
/** @var string $target */
$control->link($target);
