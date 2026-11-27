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
use function count;
use function implode;
use function md5;
use function spl_object_id;
use function substr;

// The body being composed: for which class, in which class's source, under which name for messages - and, for a body
// entered through a call, the caller's frame and the call. A function or a script's top level has no class of its own:
// it is composed for a class without members, and named by its label. A foreign body runs on another object than the
// traced one; a closure keeps the frame it is written in.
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

	private string $standing;

	private ?string $activation = null;

	private ?string $context = null;

	/** @var array<string, Expr> */
	private array $boundLocals = [];

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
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
		?self $enclosing = null,
		?string $standing = null
	)
	{
		$this->standing = $standing ?? ($enclosing !== null && $enclosing->getFile() === $file ? $enclosing->standing : $file);
		$this->label = $label;
		$this->foreign = $foreign;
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

	// The file whose code the body stands for: a model's frame is the modelled body's, so it is first-party code where
	// that body is (owner's ruling of 2026-11-27); a closure keeps its enclosing body's.
	public function getStandingFile(): string
	{
		return $this->standing;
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

	// The frame of the body calling this one, null for a body entered from outside or a closure.
	public function getCaller(): ?self
	{
		return $this->caller;
	}

	// The call entering this body, null for a body entered from outside or a closure.
	public function getCall(): ?CallLike
	{
		return $this->call;
	}

	// The chain of calls this body was entered through, empty for a body entered from outside.
	public function getCallSite(): string
	{
		return $this->callSite;
	}

	// The value the call passes to a parameter, with the frame it is read in: the argument in the caller, or the
	// parameter's default here. Null when nothing binds it - the body was entered from outside, the arguments cannot
	// be matched, or the parameter takes its argument by reference and that is not asked for.

	/**
	 * @return array{Expr, Frame}|null
	 */
	public function boundParameter(string $name, bool $byReference = false): ?array
	{
		$params = $this->node->params;
		foreach ($params as $position => $param) {
			if (!$param->var instanceof Expr\Variable || $param->var->name !== $name) {
				continue;
			}

			if (
				$this->caller === null
				|| $this->call === null
				|| $param->variadic
				|| (
					$param->byRef
					&& !$byReference
				)
			) {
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

	// The same body with locals bound to the expressions an unrolled run of a loop gives them (Loop::getUnrolled()).

	/**
	 * @param array<string, Expr> $locals
	 */
	public function withBoundLocals(array $locals): self
	{
		$frame = clone $this;
		$frame->boundLocals = $locals + $this->boundLocals;

		return $frame;
	}

	// The expression an unrolled run of a loop binds the local to, null where none does.
	public function boundLocal(string $name): ?Expr
	{
		return $this->boundLocals[$name] ?? null;
	}

	// The calls entering the body, up to the depth out, by where each is written (ValueId::allocation()).
	public function allocationContext(int $depth): string
	{
		if ($this->context !== null) {
			return $this->context;
		}

		$parts = [];
		$current = $this;
		while (count($parts) < $depth && $current->caller !== null && $current->call !== null) {
			$parts[] = $current->caller->file . ':' . $current->call->getStartFilePos();
			$current = $current->caller;
		}

		return $this->context = $parts === [] ? '' : '#' . substr(md5(implode('#', $parts)), 0, 12);
	}

	// The body runs on another object than the traced one.
	public function isForeign(): bool
	{
		return $this->foreign;
	}

	// The body as it runs on the path: its identity under the chain of calls entering it, which keys its locals.
	public function activation(): string
	{
		return $this->activation ??= $this->callSite . '>' . $this->key;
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
