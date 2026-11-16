<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;

// A method, static or function call, resolved against the class a program is composed for, never when it is built.
final class CallSite implements Node
{

	/** @var MethodCall|StaticCall|FuncCall */
	private $call;

	/**
	 * @param MethodCall|StaticCall|FuncCall $call
	 */
	public function __construct($call)
	{
		$this->call = $call;
	}

	/**
	 * @return MethodCall|StaticCall|FuncCall
	 */
	public function getCall()
	{
		return $this->call;
	}

}
