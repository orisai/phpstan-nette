<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function array_keys;
use function count;

// The questions the stores of one analysis are computing, shared by them: a question asked again while it is open, or
// asked while another question of its cycle is open, is cut, its asker gets no answer. The questions of a cycle answer
// each other as cut whichever of them is asked first, so no answer depends on the order of the asks; what was computed
// before the cycle was known is provisional, kept by its store only until no question is open. A frame may be a
// computation that is no question (a scope pass): it is never cut, and records what it consulted.
final class OpenQuestions
{

	/** @var array<int, string> */
	private array $keys = [];

	/** @var array<int, bool> */
	private array $questions = [];

	/** @var array<int, bool> */
	private array $tainted = [];

	/** @var array<int, array<string, bool>> */
	private array $consulted = [];

	/** @var array<string, int> */
	private array $open = [];

	/** @var array<string, string> */
	private array $cycleOf = [];

	/** @var array<string, list<string>> */
	private array $cycles = [];

	private int $cuts = 0;

	private int $generation = 0;

	// Whether the question is cut here: asked again while it is open, or while a question of its cycle is open.
	public function ask(string $key): bool
	{
		$at = $this->cutAt($key);
		$top = count($this->keys) - 1;
		if ($top >= 0) {
			$this->consulted[$top][$key] = $at !== null;
		}

		if ($at === null) {
			return false;
		}

		$this->cuts++;
		$members = [$key => true];
		for ($i = $at; $i <= $top; $i++) {
			if ($this->questions[$i]) {
				$members[$this->keys[$i]] = true;
			}
		}

		if (count($members) > 1 && $this->join(array_keys($members))) {
			for ($i = $at; $i <= $top; $i++) {
				$this->tainted[$i] = true;
			}
		}

		return true;
	}

	// Whether the question would be cut here; records nothing.
	public function isCut(string $key): bool
	{
		return $this->cutAt($key) !== null;
	}

	public function enter(string $key, bool $question = true): void
	{
		$at = count($this->keys);
		if ($question) {
			$this->open[$key] = $at;
		}

		$this->keys[$at] = $key;
		$this->questions[$at] = $question;
		$this->tainted[$at] = false;
		$this->consulted[$at] = [];
	}

	/**
	 * Whether what the frame computed is the answer any asker gets (not provisional), and the questions it asked itself
	 * with whether each was cut.
	 *
	 * @return array{bool, array<string, bool>}
	 */
	public function leave(): array
	{
		$top = count($this->keys) - 1;
		if ($top < 0) {
			return [true, []];
		}

		$tainted = $this->tainted[$top];
		$consulted = $this->consulted[$top];
		if ($this->questions[$top]) {
			unset($this->open[$this->keys[$top]]);
		}

		unset($this->keys[$top], $this->questions[$top], $this->tainted[$top], $this->consulted[$top]);
		if ($top === 0) {
			$this->generation++;
		} elseif ($tainted) {
			$this->tainted[$top - 1] = true;
		}

		return [!$tainted, $consulted];
	}

	// How many questions were cut so far: an answer computed while the count moved is not persisted.
	public function cuts(): int
	{
		return $this->cuts;
	}

	// Changes each time no question is open any more: a provisional answer is valid within one generation.
	public function generation(): int
	{
		return $this->generation;
	}

	private function cutAt(string $key): ?int
	{
		if (isset($this->open[$key])) {
			return $this->open[$key];
		}

		$cycle = $this->cycleOf[$key] ?? null;
		if ($cycle === null) {
			return null;
		}

		$at = null;
		foreach ($this->cycles[$cycle] as $member) {
			if (isset($this->open[$member]) && ($at === null || $this->open[$member] < $at)) {
				$at = $this->open[$member];
			}
		}

		return $at;
	}

	/**
	 * @param list<string> $keys
	 * @return bool whether the cycle is new or grew
	 */
	private function join(array $keys): bool
	{
		$target = null;
		foreach ($keys as $key) {
			if (isset($this->cycleOf[$key])) {
				$target = $this->cycleOf[$key];

				break;
			}
		}

		$target ??= $keys[0];
		$this->cycles[$target] ??= [];
		$grew = false;
		foreach ($keys as $key) {
			$cycle = $this->cycleOf[$key] ?? null;
			if ($cycle === $target) {
				continue;
			}

			$grew = true;
			foreach ($cycle === null ? [$key] : $this->cycles[$cycle] as $member) {
				$this->cycleOf[$member] = $target;
				$this->cycles[$target][] = $member;
			}

			if ($cycle !== null) {
				unset($this->cycles[$cycle]);
			}
		}

		return $grew;
	}

}
