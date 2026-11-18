<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;

// A call whose body is not read, or the arguments an entered body cannot bind: every value it is handed may be
// changed by it in any way. The handed values are the receiver, the arguments and the callee value of a whole
// call, or only the arguments passed by reference, collected by a variadic parameter or unpacked.
final class OpaqueCall
{

	// No method or function of that name is found, or the name is dynamic.
	public const UNRESOLVED = 'unresolved';

	// The body exists but cannot be read: no source, an internal function, an abstract method, no parsed node.
	public const UNREADABLE = 'unreadable';

	// The depth or the following budget is spent.
	public const LIMIT = 'limit';

	// The body is entered, but these arguments are not bound to a parameter it traces.
	public const UNBOUND = 'unbound';

	// The body is entered, but an override the trace does not read may run instead.
	public const OVERRIDABLE = 'overridable';

	// The body runs later than the call, if at all: a generator not iterated where it is created.
	public const DEFERRED = 'deferred';

	private CallLike $call;

	/** @var self::* */
	private string $reason;

	private ?string $callee;

	/** @var list<Expr> */
	private array $handed;

	/**
	 * @param self::* $reason
	 * @param list<Expr> $handed
	 */
	public function __construct(CallLike $call, string $reason, ?string $callee, array $handed)
	{
		$this->call = $call;
		$this->reason = $reason;
		$this->callee = $callee;
		$this->handed = $handed;
	}

	public function getCall(): CallLike
	{
		return $this->call;
	}

	/**
	 * @return self::*
	 */
	public function getReason(): string
	{
		return $this->reason;
	}

	// The method or function the call names, `Class::method()` or `function()`, when it is known.
	public function getCallee(): ?string
	{
		return $this->callee;
	}

	/**
	 * @return list<Expr>
	 */
	public function getHanded(): array
	{
		return $this->handed;
	}

}
