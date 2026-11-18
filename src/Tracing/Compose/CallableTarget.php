<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;

// What a callable value runs: a closure (with where it was created, and its identity when it is read from a value
// rather than written in place), a method of the traced object, a method of another object (what it is bound to and
// the class, when known), a static method or a function.
final class CallableTarget
{

	public const CLOSURE = 'closure';

	public const OWN = 'own';

	public const OBJECT = 'object';

	public const STATIC = 'static';

	public const FUNCTION = 'function';

	/** @var self::* */
	private string $kind;

	/** @var Closure|ArrowFunction|null */
	private $closure;

	private ?Frame $creation;

	private ?string $id;

	private ?ReflectionMethod $method;

	/** @var array<string, true> */
	private array $receiver;

	private ?ClassReflection $class;

	private string $name;

	private string $className;

	/**
	 * @param self::* $kind
	 * @param Closure|ArrowFunction|null $closure
	 * @param array<string, true> $receiver
	 */
	private function __construct(
		string $kind,
		$closure,
		?Frame $creation,
		?string $id,
		?ReflectionMethod $method,
		array $receiver,
		?ClassReflection $class,
		string $name,
		string $className
	)
	{
		$this->kind = $kind;
		$this->closure = $closure;
		$this->creation = $creation;
		$this->id = $id;
		$this->method = $method;
		$this->receiver = $receiver;
		$this->class = $class;
		$this->name = $name;
		$this->className = $className;
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	public static function closure($closure, Frame $creation, ?string $id): self
	{
		return new self(self::CLOSURE, $closure, $creation, $id, null, [], null, '{closure}', '');
	}

	public static function own(ReflectionMethod $method): self
	{
		return new self(
			self::OWN,
			null,
			null,
			null,
			$method,
			[],
			null,
			$method->getName(),
			$method->getDeclaringClass()->getName(),
		);
	}

	/**
	 * @param array<string, true> $receiver
	 */
	public static function object(array $receiver, string $name, ?ClassReflection $class): self
	{
		return new self(self::OBJECT, null, null, null, null, $receiver, $class, $name, '');
	}

	public static function staticMethod(string $className, string $name): self
	{
		return new self(self::STATIC, null, null, null, null, [], null, $name, $className);
	}

	public static function function(string $name): self
	{
		return new self(self::FUNCTION, null, null, null, null, [], null, $name, '');
	}

	/**
	 * @return self::*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	/**
	 * @return Closure|ArrowFunction|null
	 */
	public function getClosure()
	{
		return $this->closure;
	}

	public function getCreation(): ?Frame
	{
		return $this->creation;
	}

	public function getId(): ?string
	{
		return $this->id;
	}

	public function getMethod(): ?ReflectionMethod
	{
		return $this->method;
	}

	/**
	 * @return array<string, true>
	 */
	public function getReceiver(): array
	{
		return $this->receiver;
	}

	public function getClass(): ?ClassReflection
	{
		return $this->class;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getClassName(): string
	{
		return $this->className;
	}

	// Tells the targets of one site apart.
	public function key(): string
	{
		return $this->kind . "\0" . $this->className . "\0" . $this->name . "\0"
			. ($this->closure === null ? '' : (string) $this->closure->getStartFilePos());
	}

}
