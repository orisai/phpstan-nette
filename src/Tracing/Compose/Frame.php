<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Reflection\ClassReflection;
use function spl_object_id;

// The body being composed: for which class, in which class's source, under which name for messages - and, for a body
// entered through a call, the caller's frame and the call, which bind its parameters. A function or a script's top
// level has no class of its own: it is composed for a class without members, and named by its label. A foreign body
// runs on another object than the traced one: its $this is the receiver the call names, if any; a closure keeps the
// frame it is written in, which its captured variables are read in.
final class Frame
{

	private ClassReflection $entryClass;

	private ClassReflection $lexicalClass;

	private string $methodName;

	private string $file;

	private string $key;

	/** @var ClassMethod|Function_|Closure|ArrowFunction */
	private $node;

	private ?self $caller;

	private ?CallLike $call;

	private string $callSite;

	private ?string $label;

	private bool $foreign;

	/** @var array{Expr, Frame}|null */
	private ?array $boundThis;

	private ?self $enclosing;

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @param array{Expr, Frame}|null $boundThis
	 */
	public function __construct(
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $methodName,
		string $file,
		string $key,
		$node,
		?self $caller = null,
		?CallLike $call = null,
		?string $label = null,
		bool $foreign = false,
		?array $boundThis = null,
		?self $enclosing = null
	)
	{
		$this->label = $label;
		$this->foreign = $foreign;
		$this->boundThis = $foreign ? $boundThis : null;
		$this->enclosing = $enclosing;
		$this->node = $node;
		$this->caller = $caller;
		$this->call = $caller === null ? null : $call;
		$this->callSite = $caller === null || $call === null
			? ($enclosing === null ? '' : $enclosing->getCallSite() . '>' . $enclosing->getKey())
			: $caller->getCallSite() . '>' . $caller->getKey() . ':' . spl_object_id($call);
		$this->entryClass = $entryClass;
		$this->lexicalClass = $lexicalClass;
		$this->methodName = $methodName;
		$this->file = $file;
		$this->key = $key;
	}

	public function getEntryClass(): ClassReflection
	{
		return $this->entryClass;
	}

	public function getLexicalClass(): ClassReflection
	{
		return $this->lexicalClass;
	}

	public function getMethodName(): string
	{
		return $this->methodName;
	}

	public function getFile(): string
	{
		return $this->file;
	}

	// The body's identity (file and start line, or a closure's), for locals and recursion.
	public function getKey(): string
	{
		return $this->key;
	}

	/**
	 * @return ClassMethod|Function_|Closure|ArrowFunction
	 */
	public function getNode()
	{
		return $this->node;
	}

	// The chain of calls this body was entered through, empty for a body entered from outside.
	public function getCallSite(): string
	{
		return $this->callSite;
	}

	// The value the call passes to a parameter, with the frame it is read in: the argument in the caller, or the
	// parameter's default here. Null when nothing binds it - the body was entered from outside, or the arguments
	// cannot be matched.

	/**
	 * @return array{Expr, Frame}|null
	 */
	public function boundParameter(string $name): ?array
	{
		$params = $this->node->params;
		foreach ($params as $position => $param) {
			if (!$param->var instanceof Expr\Variable || $param->var->name !== $name) {
				continue;
			}

			if ($this->caller === null || $this->call === null || $param->variadic || $param->byRef) {
				return null;
			}

			$positional = true;
			$index = 0;
			foreach ($this->call->getRawArgs() as $arg) {
				if (!$arg instanceof Arg || $arg->unpack) {
					return null;
				}

				if ($arg->name !== null) {
					$positional = false;
					if ($arg->name->toString() === $name) {
						return [$arg->value, $this->caller];
					}

					continue;
				}

				if ($positional && $index === $position) {
					return [$arg->value, $this->caller];
				}

				$index++;
			}

			return $param->default === null ? null : [$param->default, $this];
		}

		return null;
	}

	// The body runs on another object than the traced one.
	public function isForeign(): bool
	{
		return $this->foreign;
	}

	// What $this is in a foreign body, read in the frame given: the receiver of the call that entered it, or of the
	// call that entered the body calling it on $this; null for an object created there or a static call.

	/**
	 * @return array{Expr, Frame}|null
	 */
	public function boundThis(): ?array
	{
		return $this->boundThis;
	}

	// The frame a closure is written in, when it is composed where it is written.
	public function getEnclosing(): ?self
	{
		return $this->enclosing;
	}

	// A function or a script's top level: no class, and no $this.
	public function isFree(): bool
	{
		return $this->label !== null;
	}

	public function label(): string
	{
		return $this->label ?? $this->lexicalClass->getName() . '::' . $this->methodName . '()';
	}

}
