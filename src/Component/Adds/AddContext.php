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

// Where a site of ComponentAddExtractor is: the class-like and the member holding it, the function-like whose
// variables it reads, and what `$this` is there.
final class AddContext
{

	private const NOT_OBJECTS = ['array', 'string', 'int', 'float', 'bool', 'true', 'false', 'null', 'void', 'never'];

	private ?string $class;

	private bool $inClass;

	private bool $trait;

	private string $member;

	private ?FunctionLike $function;

	/** @var array<Node> */
	private array $statements;

	private bool $static;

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
		bool $static = false
	)
	{
		$this->class = $class;
		$this->inClass = $inClass;
		$this->trait = $trait;
		$this->member = $member;
		$this->function = $function;
		$this->statements = $statements;
		$this->static = $static;
	}

	/**
	 * @param array<Node> $statements
	 */
	public function entering(string $member, FunctionLike $function, array $statements, bool $static = false): self
	{
		return new self($this->class, $this->inClass, $this->trait, $member, $function, $statements, $static);
	}

	/**
	 * @param array<Node> $statements
	 */
	public function enteringClosure(FunctionLike $function, array $statements, bool $static): self
	{
		return new self(
			$this->class,
			$this->inClass,
			$this->trait,
			$this->member . ComponentAdd::CLOSURE,
			$function,
			$statements,
			$static || $this->static,
		);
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
