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

	private bool $iterated;

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_ $call
	 */
	public function __construct($call, bool $iterated = false)
	{
		$this->call = $call;
		$this->iterated = $iterated;
	}

	// The call's value is iterated where it is made (`foreach ($this->rows() as …)`, `yield from`,
	// `iterator_to_array()`), so a generator it returns runs there.
	public function isIterated(): bool
	{
		return $this->iterated;
	}

	/**
	 * @return MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_
	 */
	public function getCall()
	{
		return $this->call;
	}

}
