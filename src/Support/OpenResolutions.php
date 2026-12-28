<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function array_intersect_key;
use function array_keys;
use function array_pop;
use function count;

/**
 * What type extensions are resolving, which they leave to PHPStan when asked for it again meanwhile, and what each open
 * scope pass asked them for (docs/internals/forms.md, "No answer depends on which ran first").
 */
final class OpenResolutions
{

	/** @var list<callable(): string> the places being resolved, the innermost last */
	private array $resolving = [];

	/** @var list<array<string, true>> */
	private array $asked = [];

	/**
	 * Notes that the pass open here asks for the type at the place.
	 *
	 * @param callable(): string $place
	 */
	public function ask(callable $place): void
	{
		if ($this->asked !== []) {
			$this->take([$place() => true]);
		}
	}

	/**
	 * @param callable(): string $place
	 */
	public function enter(callable $place): void
	{
		$this->resolving[] = $place;
	}

	public function leave(): void
	{
		array_pop($this->resolving);
	}

	/**
	 * @template T
	 * @param callable(): T $pass
	 * @return array{T, array<string, true>} the result and the places it asked for, the passes beneath it included
	 */
	public function during(callable $pass): array
	{
		$at = count($this->asked);
		$this->asked[$at] = [];
		try {
			$result = $pass();
		} finally {
			$asked = $this->asked[$at];
			array_pop($this->asked);
			$this->take($asked);
		}

		return [$result, $asked];
	}

	/**
	 * Notes the places a pass taken here asked for as asked for by the pass open here.
	 *
	 * @param array<string, true> $places
	 */
	public function take(array $places): void
	{
		$top = count($this->asked) - 1;
		if ($top >= 0) {
			$this->asked[$top] += $places;
		}
	}

	/**
	 * The places being resolved here: a pass that asked for them is the same only where the same ones are.
	 *
	 * @param array<string, true> $places
	 * @return list<string>
	 */
	public function among(array $places): array
	{
		$resolving = [];
		foreach ($places === [] ? [] : $this->resolving as $place) {
			$resolving[$place()] = true;
		}

		return array_keys(array_intersect_key($places, $resolving));
	}

}
