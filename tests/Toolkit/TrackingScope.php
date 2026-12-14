<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;

/** What PHPStan hands rules and extensions from 2.3, as one interface a test double can be built from. */
interface TrackingScope extends Scope, NodeCallbackInvoker, CollectedDataEmitter, DependencyTracker
{

}
