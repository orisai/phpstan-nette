<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

/**
 * One first-party site that may add a child to a container (ADD), or that hands a value that may be an object to a call
 * (HAND).
 *
 * @phpstan-type AddData array{0: self::ADD|self::HAND, 1: string|null, 2: string, 3: list<list<string>>, 4: list<string>, 5: list<string>, 6: int, 7: array<int|string, list<string>>, 8: string|null, 9: list<string>}
 */
final class ComponentAdd
{

	public const ADD = 'add';

	public const HAND = 'hand';

	/** The first element of the callee of an ADD that is an `add*()` call, which adds only to a form container. */
	public const FORMS_ADD = 'forms';

	/** The position of what a handed value holds, which reaches the code by an argument of any position. */
	public const HELD = -3;

	public const UNPACKED = -2;

	public const NAMED = -1;

	public const CLOSURE = '{closure}';

	public const LOOKUP_SEPARATOR = ':';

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

	/** @var list<string> */
	private array $value;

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
		$add->value = $data[9];

		return $add;
	}

	/**
	 * @return AddData
	 */
	public function toArray(): array
	{
		return [
			$this->kind,
			$this->class,
			$this->member,
			$this->origins,
			$this->name,
			$this->callee,
			$this->position,
			$this->arguments,
			$this->argumentName,
			$this->value,
		];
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
	 * @return list<list<string>> the receiver's origins of an ADD, the argument's of a HAND
	 */
	public function getOrigins(): array
	{
		return $this->origins;
	}

	/**
	 * @return list<string> the name of an ADD, none when it is not a literal or a class constant
	 */
	public function getName(): array
	{
		return $this->name;
	}

	/**
	 * @return list<string> the callee of a HAND; of an ADD the method of an `add*()` call, FORMS_ADD first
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
	 * @return list<string> the classes a `new` written there creates, none when it may be anything else
	 */
	public function getValue(): array
	{
		return $this->value;
	}

	/**
	 * The kind an origin starts from, past its hops (a call, a property, an element, an iteration, a constructor's
	 * parameter).
	 *
	 * @param list<string> $origin
	 */
	public static function root(array $origin): string
	{
		$at = 0;
		while (true) {
			$kind = $origin[$at] ?? '';
			if ($kind === 'call' || $kind === 'prop' || $kind === 'param') {
				$at += 2;
			} elseif ($kind === 'dim' || $kind === 'iter') {
				$at++;
			} else {
				return $kind;
			}
		}
	}

	/**
	 * @return list<string> for a constructor, the name the call's argument at the position or of the parameter spells
	 */
	public function argumentNameAt(int $position, string $parameter): array
	{
		return $this->arguments[$position] ?? $this->arguments[$parameter] ?? [];
	}

}
