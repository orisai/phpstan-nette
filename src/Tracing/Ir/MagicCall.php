<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr\MethodCall;

// A method PHP calls on an object by itself — `__toString()` of a converted object, `count()` of a counted one, the
// iterator methods of an iterated one, `offsetGet()`/`offsetSet()`/`offsetExists()`/`offsetUnset()` of an element
// access: it runs when the object's class declares it.
/**
 * @internal
 */
final class MagicCall implements Node
{

	private MethodCall $call;

	public function __construct(MethodCall $call)
	{
		$this->call = $call;
	}

	public function getCall(): MethodCall
	{
		return $this->call;
	}

}
