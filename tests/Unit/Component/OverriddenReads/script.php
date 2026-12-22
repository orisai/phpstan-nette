<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

$control = new NestedReadControl();
$grid = $control['grid'];
$grid['nope']->getName();
