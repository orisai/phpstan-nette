<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

/**
 * @phpstan-type AddData array{0: self::ADD|self::HAND, 1: string|null, 2: string, 3: list<list<string>>, 4: list<string>, 5: list<string>, 6: int, 7: array<int|string, list<string>>, 8: string|null}
 */
// One first-party site that may add a child to a container (ADD: the receiver's origins and the name, none when it is
// not a literal or a class constant), or that hands a value that may be an object to a call (HAND: the argument's
// origins, the callee, the argument's position or name, and for a constructor the names the call's arguments spell).
final class ComponentAdd
{

	public const ADD = 'add';

	public const HAND = 'hand';

	public const UNPACKED = -2;

	public const NAMED = -1;

	public const CLOSURE = '{closure}';

	private string $file;

	/** @var self::ADD|self::HAND */
	private string $kind;

	private ?string $class;

	private string $member;

	/** @var list<list<string>> */
	private array $origins;

	/** @var list<string> */
	private array $name;

	/** @var list<string> */
	private array $callee;

	private int $position;

	/** @var array<int|string, list<string>> */
	private array $arguments;

	private ?string $argumentName;

	/**
	 * @param AddData $data
	 */
	public static function fromArray(string $file, array $data): self
	{
		$add = new self();
		$add->file = $file;
		$add->kind = $data[0];
		$add->class = $data[1];
		$add->member = $data[2];
		$add->origins = $data[3];
		$add->name = $data[4];
		$add->callee = $data[5];
		$add->position = $data[6];
		$add->arguments = $data[7];
		$add->argumentName = $data[8];

		return $add;
	}

	public function getFile(): string
	{
		return $this->file;
	}

	/**
	 * @return self::ADD|self::HAND
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getClass(): ?string
	{
		return $this->class;
	}

	public function getMember(): string
	{
		return $this->member;
	}

	/**
	 * @return list<list<string>>
	 */
	public function getOrigins(): array
	{
		return $this->origins;
	}

	/**
	 * @return list<string>
	 */
	public function getName(): array
	{
		return $this->name;
	}

	/**
	 * @return list<string>
	 */
	public function getCallee(): array
	{
		return $this->callee;
	}

	public function getPosition(): int
	{
		return $this->position;
	}

	public function getArgumentName(): ?string
	{
		return $this->argumentName;
	}

	/**
	 * @return list<string>
	 */
	public function argumentNameAt(int $position, string $parameter): array
	{
		return $this->arguments[$position] ?? $this->arguments[$parameter] ?? [];
	}

}
