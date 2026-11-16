<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;

// A method, static, function or constructor call, resolved against the class a program is composed for, never when
// it is built.
final class CallSite implements Node
{

	/** @var MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_ */
	private $call;

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_ $call
	 */
	public function __construct($call)
	{
		$this->call = $call;
	}

	/**
	 * @return MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_
	 */
	public function getCall()
	{
		return $this->call;
	}

}
