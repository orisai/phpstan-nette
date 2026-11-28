<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Debug;

use PhpParser\Node\Expr\CallLike;
use ReflectionMethod;

// Public API: what a call does in a domain's words, for dumpTrace(): a service implementing it and tagged
// orisai.nette.tracing.traceLabeller gives a one-line label for a call the dumped object took part in, or null. $target
// is the method the trace resolved the call to, null when it resolved none.
interface TraceLabeller
{

	public function label(CallLike $call, ?ReflectionMethod $target): ?string;

}
