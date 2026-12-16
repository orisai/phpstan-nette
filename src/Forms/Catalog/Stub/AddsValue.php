<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\TagValue;
use function array_map;
use function implode;
use function ksort;

/**
 * The components a method registers, by parameter position.
 */
final class AddsValue implements TagValue
{

	/** @var array<int, array{string, string|null}> */
	private array $registrations;

	/**
	 * @param array<int, array{string, string|null}> $registrations the parameter name where written and the class,
	 *     by parameter position
	 */
	public function __construct(array $registrations)
	{
		ksort($registrations);
		$this->registrations = $registrations;
	}

	/**
	 * @return array<int, array{string, string|null}>
	 */
	public function getRegistrations(): array
	{
		return $this->registrations;
	}

	public function equals(TagValue $other): bool
	{
		if (!$other instanceof self) {
			return false;
		}

		$classes = static fn (array $registrations): array => array_map(
			static fn (array $registration): ?string => $registration[1],
			$registrations,
		);

		return $classes($this->registrations) === $classes($other->registrations);
	}

	public function describe(): string
	{
		$parts = [];
		foreach ($this->registrations as [$name, $class]) {
			$parts[] = '$' . $name . ($class === null ? '' : ' ' . $class);
		}

		return implode(', ', $parts);
	}

}
