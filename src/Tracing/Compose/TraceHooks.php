<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt;
use ReflectionMethod;

// What a domain and a lifecycle model add to plain control flow.
interface TraceHooks
{

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState;

	// True when the call's effects are accounted for apart, so the composer neither enters nor models it.
	public function skipsCall(ReflectionMethod $target, Frame $frame): bool;

	// A call the composer does not enter: the flow bucket the path leaves by and the path, or null when the call
	// has no modelled effect.

	/**
	 * @param MethodCall|StaticCall $call
	 * @return array{string, PathState}|null
	 */
	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array;

	// True when an entered call never returns although its declaration does not say so (PHPStan's
	// earlyTerminatingMethodCalls naming a first-party method).
	public function terminates(ReflectionMethod $target, Frame $frame): bool;

	// Whether a branch condition holds on a path: true, false, or null when that path does not decide it.
	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool;

}
