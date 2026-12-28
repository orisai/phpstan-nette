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

	/** @var array<string, int> how many times each place is being resolved */
	private array $resolving = [];

	/** @var list<array<string, true>> */
	private array $asked = [];

	/** Notes that the pass open here asks for the type at the place. */
	public function ask(string $place): void
	{
		$this->take([$place => true]);
	}

	public function enter(string $place): void
	{
		$this->resolving[$place] = ($this->resolving[$place] ?? 0) + 1;
	}

	public function leave(string $place): void
	{
		$this->resolving[$place]--;
		if ($this->resolving[$place] === 0) {
			unset($this->resolving[$place]);
		}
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
		return array_keys(array_intersect_key($places, $this->resolving));
	}

}
