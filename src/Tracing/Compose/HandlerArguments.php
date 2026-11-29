<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;

// The arguments an event hands each handler held in its property, where they differ by handler (a framework giving a
// parameter its object by the parameter's declared type): null hands the handler the event call's own arguments. The
// nodes returned for the same handler must be the same.
interface HandlerArguments
{

	/**
	 * @param MethodCall|NullsafeMethodCall $event
	 * @return list<Arg>|null
	 */
	public function of(CallableTarget $handler, $event, Frame $frame): ?array;

}
