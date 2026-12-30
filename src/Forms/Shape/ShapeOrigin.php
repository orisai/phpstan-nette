<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use function array_merge;
use function array_unique;
use function array_values;
use function sort;
use const SORT_REGULAR;

/**
 * Where a form or a container comes from: the methods creating it, and of its children held on some paths only the
 * methods adding them with the condition around the add. It tells about the code only: two shapes are equal whatever it is.
 *
 * @phpstan-type Add array{string, list<string>}
 * @phpstan-type ShapeOriginData array{list<string>, array<int|string, list<Add>>, array<int|string, list<string>>, array<int|string, list<string>>}
 */
final class ShapeOrigin
{

	/** @var list<string> */
	private array $creators;

	/** @var array<int|string, list<Add>> */
	private array $adds;

	/** @var array<int|string, list<string>> */
	private array $holding;

	/** @var array<int|string, list<string>> */
	private array $lacking;

	/**
	 * @param list<string> $creators the methods creating it, as `Class::method()`
	 * @param array<int|string, list<Add>> $adds child => method adding it and the terms of the condition around the add, none where no condition of `$this` decides it
	 * @param array<int|string, list<string>> $holding child => the creators of the variants with it, of a child others lack
	 * @param array<int|string, list<string>> $lacking child => the creators of the variants without it
	 */
	public function __construct(array $creators = [], array $adds = [], array $holding = [], array $lacking = [])
	{
		$this->creators = $creators;
		$this->adds = $adds;
		$this->holding = $holding;
		$this->lacking = $lacking;
	}

	/**
	 * @param ShapeOriginData $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(...$data);
	}

	/**
	 * @return ShapeOriginData
	 */
	public function toArray(): array
	{
		return [$this->creators, $this->adds, $this->holding, $this->lacking];
	}

	/**
	 * @return list<Add>
	 */
	public function addsOf(string $name): array
	{
		return $this->adds[$name] ?? [];
	}

	/**
	 * @return list<string> the methods making the variants with the child
	 */
	public function holdersOf(string $name): array
	{
		$holders = $this->holding[$name] ?? [];
		foreach ($this->adds[$name] ?? [] as [$method]) {
			$holders[] = $method;
		}

		return self::sorted($holders);
	}

	/**
	 * @return list<string> the methods making the variants without the child
	 */
	public function lackersOf(string $name): array
	{
		return $this->lacking[$name] ?? [];
	}

	/**
	 * The one of a container other methods add to: which of them ran is no variant of its creator.
	 */
	public function ofAddsOnly(): self
	{
		return new self([], $this->adds);
	}

	/**
	 * @param array<int|string, mixed> $held the children of this one
	 * @param array<int|string, mixed> $otherHeld the children of the other
	 */
	public function joinedWith(self $other, array $held, array $otherHeld): self
	{
		$adds = $this->adds;
		foreach ($other->adds as $name => $added) {
			$merged = array_values(array_unique(array_merge($adds[$name] ?? [], $added), SORT_REGULAR));
			sort($merged);
			$adds[$name] = $merged;
		}

		$holding = self::merged($this->holding, $other->holding);
		$lacking = self::merged($this->lacking, $other->lacking);
		foreach ([[$held, $otherHeld, $this, $other], [$otherHeld, $held, $other, $this]] as [$with, $without, $holder, $lacker]) {
			foreach ($with as $name => $_) {
				if (!isset($without[$name])) {
					$holding = self::merged($holding, [$name => $holder->creators]);
					$lacking = self::merged($lacking, [$name => $lacker->creators]);
				}
			}
		}

		return new self(self::sorted([...$this->creators, ...$other->creators]), $adds, $holding, $lacking);
	}

	/**
	 * @param array<int|string, list<string>> $left
	 * @param array<int|string, list<string>> $right
	 * @return array<int|string, list<string>>
	 */
	private static function merged(array $left, array $right): array
	{
		foreach ($right as $name => $methods) {
			$methods = self::sorted([...($left[$name] ?? []), ...$methods]);
			if ($methods !== []) {
				$left[$name] = $methods;
			}
		}

		return $left;
	}

	/**
	 * @param list<string> $methods
	 * @return list<string>
	 */
	private static function sorted(array $methods): array
	{
		$methods = array_values(array_unique($methods));
		sort($methods);

		return $methods;
	}

}
