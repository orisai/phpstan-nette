<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;
use function in_array;
use function strtolower;

/**
 * Where a site of ComponentAddExtractor is: the class-like and the member holding it, the function-like whose
 * variables it reads, and what `$this` is there.
 */
final class AddContext
{

	public const NOT_OBJECTS = ['array', 'string', 'int', 'float', 'bool', 'true', 'false', 'null', 'void', 'never'];

	private ?string $class;

	private bool $inClass;

	private bool $trait;

	private string $member;

	private ?FunctionLike $function;

	/** @var array<Node> */
	private array $statements;

	private bool $static;

	private bool $typed;

	private ?self $outer = null;

	/**
	 * @param array<Node> $statements
	 */
	public function __construct(
		?string $class,
		bool $inClass,
		bool $trait,
		string $member,
		?FunctionLike $function,
		array $statements,
		bool $static = false,
		bool $typed = true
	)
	{
		$this->class = $class;
		$this->inClass = $inClass;
		$this->trait = $trait;
		$this->member = $member;
		$this->function = $function;
		$this->statements = $statements;
		$this->static = $static;
		$this->typed = $typed;
	}

	/**
	 * @param array<Node> $statements
	 */
	public function entering(
		string $member,
		FunctionLike $function,
		array $statements,
		bool $static = false,
		bool $typed = true
	): self
	{
		return new self(
			$this->class,
			$this->inClass,
			$this->trait,
			$member,
			$function,
			$statements,
			$static,
			$typed && !$this->trait,
		);
	}

	/**
	 * @param array<Node> $statements
	 */
	public function enteringClosure(FunctionLike $function, array $statements, bool $static, bool $typed = true): self
	{
		$closure = new self(
			$this->class,
			$this->inClass,
			$this->trait,
			$this->member . ComponentAdd::CLOSURE,
			$function,
			$statements,
			$static || $this->static,
			$typed && $this->typed,
		);
		$closure->outer = $this;

		return $closure;
	}

	/** The context a closure or an arrow function is created in, whose variables it captures. */
	public function getOuter(): ?self
	{
		return $this->outer;
	}

	/**
	 * Whether PHPStan's types of the context's expressions may refine its facts: not in a trait, whose body is analysed
	 * in the classes using it, nor in a body reaching its variables in a way PHPStan does not model.
	 */
	public function isTyped(): bool
	{
		return $this->typed;
	}

	public function getClass(): ?string
	{
		return $this->class;
	}

	public function getMember(): string
	{
		return $this->member;
	}

	public function getFunction(): ?FunctionLike
	{
		return $this->function;
	}

	/**
	 * @return array<Node>
	 */
	public function getStatements(): array
	{
		return $this->statements;
	}

	/**
	 * @return list<string>
	 */
	public function thisOrigin(): array
	{
		if ($this->static || !$this->inClass) {
			return ['none'];
		}

		if ($this->class === null) {
			return ['unknown'];
		}

		return $this->trait ? ['trait', $this->class] : ['this'];
	}

	/**
	 * @return list<list<string>>
	 */
	public function typeOrigins(?Node $type): array
	{
		if ($type instanceof NullableType) {
			return $this->typeOrigins($type->type);
		}

		if ($type instanceof UnionType || $type instanceof IntersectionType) {
			$origins = [];
			foreach ($type->types as $inner) {
				foreach ($this->typeOrigins($inner) as $origin) {
					if ($origin !== ['none'] && !in_array($origin, $origins, true)) {
						$origins[] = $origin;
					}
				}
			}

			return $origins === [] ? [['none']] : $origins;
		}

		if ($type instanceof Identifier) {
			$name = strtolower($type->toString());
			if (in_array($name, self::NOT_OBJECTS, true)) {
				return [['none']];
			}

			return $name === 'self' || $name === 'static' ? [$this->thisClassOrigin()] : [['unknown']];
		}

		if ($type instanceof Name) {
			$name = strtolower($type->toString());

			return $name === 'self' || $name === 'static' ? [$this->thisClassOrigin()] : [['type', $type->toString()]];
		}

		return [['unknown']];
	}

	/**
	 * @return list<string>
	 */
	private function thisClassOrigin(): array
	{
		return $this->class === null || $this->trait ? ['unknown'] : ['type', $this->class];
	}

}
