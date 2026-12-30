<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use function array_diff;
use function array_merge;
use function array_unique;
use function array_values;
use function sort;

/**
 * The reasons a shape is open: the value axis (getReasons()) for build steps that lost a field's value, the name axis
 * (getNameReasons()) for those that added a component under a name the walk could not determine.
 */
final class UnknownInfo
{

	/** @var list<string> */
	private array $reasons;

	/** @var list<string> */
	private array $nameReasons;

	/**
	 * @param list<string> $reasons
	 * @param list<string> $nameReasons
	 */
	public function __construct(array $reasons = [], array $nameReasons = [])
	{
		$this->reasons = $reasons;
		$this->nameReasons = $nameReasons;
	}

	public function hasUnknown(): bool
	{
		return $this->reasons !== [];
	}

	public function hasNameUnknown(): bool
	{
		return $this->nameReasons !== [];
	}

	/** @return list<string> */
	public function getReasons(): array
	{
		return $this->reasons;
	}

	/** @return list<string> */
	public function getNameReasons(): array
	{
		return $this->nameReasons;
	}

	public function withReason(string $reason): self
	{
		return new self(self::add($this->reasons, $reason), $this->nameReasons);
	}

	public function withNameReason(string $reason): self
	{
		return new self($this->reasons, self::add($this->nameReasons, $reason));
	}

	public function withoutReason(string $reason): self
	{
		return new self(array_values(array_diff($this->reasons, [$reason])), $this->nameReasons);
	}

	public function merge(self $other): self
	{
		return new self(
			self::union($this->reasons, $other->reasons),
			self::union($this->nameReasons, $other->nameReasons),
		);
	}

	/**
	 * @param list<string> $reasons
	 * @return list<string>
	 */
	private static function add(array $reasons, string $reason): array
	{
		$reasons[] = $reason;
		$reasons = array_values(array_unique($reasons));
		sort($reasons);

		return $reasons;
	}

	/**
	 * @param list<string> $left
	 * @param list<string> $right
	 * @return list<string>
	 */
	private static function union(array $left, array $right): array
	{
		// Both sides are sorted and deduplicated already.
		if ($left === [] || $right === []) {
			return $left === [] ? $right : $left;
		}

		$merged = array_values(array_unique(array_merge($left, $right)));
		sort($merged);

		return $merged;
	}

}
