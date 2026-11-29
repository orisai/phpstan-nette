<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function array_diff_key;
use function array_keys;
use function array_pop;
use function count;

// The questions the stores of one analysis are computing, shared by them: a question asked again while it is open, or
// asked while another question of its cycle is open, is cut, its asker gets no answer. The questions of a cycle answer
// each other as cut whichever of them is asked first, so no answer depends on the order of the asks; what was computed
// before the cycle was known is provisional, kept by its store only until no question is open. A frame may be a
// computation that is no question (a scope pass): it is never cut, and records what it consulted. A guard is a
// computation that is no question but has no answer when it re-enters itself with no question asked in between
// (guard()): its cut is its own, it joins no cycle, and what the frames above it computed with it cut is provisional
// while it is open (taint reasons, valid()); re-entered through a question it runs again, nested, as it would where the
// question is asked first, so the question's answer is the same whoever asked first.
final class OpenQuestions
{

	private const CYCLE = "\0cycle";

	/** @var array<int, string> */
	private array $keys = [];

	/** @var array<int, bool> */
	private array $questions = [];

	/** @var array<int, bool> */
	private array $guards = [];

	/** @var array<string, list<int>> */
	private array $guardOpen = [];

	/** @var array<int, array<string, true>> */
	private array $tainted = [];

	/** @var array<string, true> */
	private array $lastTaint = [];

	/** @var array<int, array<string, bool>> */
	private array $consulted = [];

	/** @var array<string, int> */
	private array $open = [];

	/** @var array<string, string> */
	private array $cycleOf = [];

	/** @var array<string, list<string>> */
	private array $cycles = [];

	/** @var array<int, array<string, true>> */
	private array $cutBeneath = [];

	/** @var array<string, true> */
	private array $lastCut = [];

	/** @var array<string, true> */
	private array $lastRaised = [];

	private int $cuts = 0;

	private int $generation = 0;

	/** @var array<string, int> */
	private array $computations = [];

	// A value no store and no memo served, computed by the store of that kind: a run with every store kept computes none.
	public function computing(string $kind): void
	{
		$this->computations[$kind] = ($this->computations[$kind] ?? 0) + 1;
	}

	/**
	 * @return array<string, int>
	 */
	public function computations(): array
	{
		return $this->computations;
	}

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
		if ($top >= 0) {
			$this->cutBeneath[$top][$key] = true;
		}

		$members = [$key => true];
		for ($i = $at; $i <= $top; $i++) {
			if ($this->questions[$i]) {
				$members[$this->keys[$i]] = true;
			}
		}

		if (count($members) > 1 && $this->join(array_keys($members))) {
			for ($i = $at; $i <= $top; $i++) {
				$this->tainted[$i][self::CYCLE] = true;
			}
		}

		return true;
	}

	// Whether the guarded computation re-enters itself here with no question asked since it was entered: then it is cut,
	// for itself only, and every frame above it is provisional for as long as the guard is open.
	public function guard(string $key): bool
	{
		$at = $this->guardCutAt($key);
		if ($at === null) {
			return false;
		}

		$top = count($this->keys) - 1;

		$this->cuts++;
		$this->cutBeneath[$top][$key] = true;
		for ($i = $at + 1; $i <= $top; $i++) {
			$this->tainted[$i][$key] = true;
		}

		return true;
	}

	public function enterGuard(string $key): void
	{
		$this->enter($key, false);
		$at = count($this->keys) - 1;
		$this->guardOpen[$key][] = $at;
		$this->guards[$at] = true;
	}

	// Whether the question would be cut here; records nothing.
	public function isCut(string $key): bool
	{
		return $this->cutAt($key) !== null || $this->guardCutAt($key) !== null;
	}

	public function enter(string $key, bool $question = true): void
	{
		$at = count($this->keys);
		if ($question) {
			$this->open[$key] = $at;
		}

		$this->keys[$at] = $key;
		$this->questions[$at] = $question;
		$this->guards[$at] = false;
		$this->tainted[$at] = [];
		$this->consulted[$at] = [];
		$this->cutBeneath[$at] = [];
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
		$own = $this->questions[$top] || $this->guards[$top];
		if ($this->guards[$top]) {
			unset($tainted[$this->keys[$top]]);
		}

		$consulted = $this->consulted[$top];
		$this->lastCut = $this->cutBeneath[$top];
		$this->lastTaint = $tainted;
		unset($this->cutBeneath[$top]);
		$this->lastRaised = [];
		if ($top > 0) {
			$up = $this->lastCut;
			if ($own) {
				unset($up[$this->keys[$top]]);
			}

			$this->lastRaised = array_diff_key($up, $this->cutBeneath[$top - 1]);
			$this->cutBeneath[$top - 1] += $up;
		}

		if ($this->questions[$top]) {
			unset($this->open[$this->keys[$top]]);
		} elseif ($this->guards[$top]) {
			array_pop($this->guardOpen[$this->keys[$top]]);
			if ($this->guardOpen[$this->keys[$top]] === []) {
				unset($this->guardOpen[$this->keys[$top]]);
			}
		}

		unset(
			$this->keys[$top],
			$this->questions[$top],
			$this->guards[$top],
			$this->tainted[$top],
			$this->consulted[$top],
		);
		if ($top === 0) {
			$this->generation++;
		} elseif ($tainted !== []) {
			$this->tainted[$top - 1] += $tainted;
		}

		return [$tainted === [], $consulted];
	}

	// The questions cut inside the frame left last, its nested frames included (a nested question cut only inside its own
	// frame left out).

	/**
	 * @return list<string>
	 */
	public function lastCut(): array
	{
		return array_keys($this->lastCut);
	}

	// Whether the value of the frame left last is the answer of its key for every asker in every order, so a store may
	// keep it across runs: it is not provisional, and nothing was cut beneath it but the frame's own question (its cut of
	// itself is a property of its key). The cuts of a completed cycle beneath it are absorbed by the member answering
	// with them (absorb()), the dependencies of every member in that answer.
	public function lastStorable(?string $own = null): bool
	{
		if ($this->lastTaint !== []) {
			return false;
		}

		foreach ($this->lastCut as $key => $_) {
			if ($key !== $own) {
				return false;
			}
		}

		return true;
	}

	// The cuts leaving the frame left last added to the open frame, which it had not met before.

	/**
	 * @return list<string>
	 */
	public function lastRaised(): array
	{
		return array_keys($this->lastRaised);
	}

	// The questions of a completed cycle, cut while a member was computed: its answer is the same whoever asks first, so
	// for the open frame, which asked that member, they are no cut of its own. The caller passes only what leaving the
	// member raised (lastRaised()), never a cut the open frame met itself.

	/**
	 * @param list<string> $keys
	 */
	public function absorb(array $keys): void
	{
		$top = count($this->keys) - 1;
		foreach ($top >= 0 ? $keys : [] as $key) {
			unset($this->cutBeneath[$top][$key]);
		}
	}

	// Computes as if no question were open, the cycles known: a member of a cycle asked to complete the cycle is answered
	// as where it is asked first. The frames open here record nothing of it, and what they computed before is valid for
	// one generation, which ends here.

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function detached(callable $compute)
	{
		$saved = [
			$this->keys,
			$this->questions,
			$this->guards,
			$this->guardOpen,
			$this->tainted,
			$this->consulted,
			$this->open,
			$this->cutBeneath,
		];
		$this->keys = $this->questions = $this->guards = $this->guardOpen = [];
		$this->tainted = $this->consulted = $this->open = $this->cutBeneath = [];
		try {
			return $compute();
		} finally {
			[
				$this->keys,
				$this->questions,
				$this->guards,
				$this->guardOpen,
				$this->tainted,
				$this->consulted,
				$this->open,
				$this->cutBeneath,
			] = $saved;
			$this->lastCut = $this->lastTaint = $this->lastRaised = [];
			$this->generation++;
		}
	}

	// An answer computed earlier with these questions cut, reused by the open frame: the frame depends on them as if it
	// had cut them itself.

	/**
	 * @param list<string> $cut
	 */
	public function reuse(array $cut): void
	{
		$top = count($this->keys) - 1;
		if ($top < 0) {
			return;
		}

		foreach ($cut as $key) {
			$this->cutBeneath[$top][$key] = true;
		}
	}

	// Why the frame left last is provisional: a cycle, or the guards open beneath it that were cut above them; empty
	// when it is not.

	/**
	 * @return list<string>
	 */
	public function lastTaint(): array
	{
		return array_keys($this->lastTaint);
	}

	// A provisional value reused by the open frame makes what the frame computes provisional too, for the same reasons.

	/**
	 * @param list<string> $reasons
	 */
	public function taint(array $reasons = [self::CYCLE]): void
	{
		$top = count($this->keys) - 1;
		foreach ($top >= 0 ? $reasons : [] as $reason) {
			$this->tainted[$top][$reason] = true;
		}
	}

	// A value of a frame of the open questions, computed once more where it came out provisional with no question open:
	// the cycle that made it so is known by then, so the second computation cuts its members at their first ask. The
	// second value is the answer whatever it is, so a computation runs at most twice (a provisional value is kept only
	// within its generation, which ends as the computation leaves the outermost frame).

	/**
	 * @template T
	 * @param callable(): array{T, bool} $attempt
	 * @return T
	 */
	public function settling(callable $attempt)
	{
		[$value, $provisional] = $attempt();
		if ($provisional && $this->isIdle()) {
			[$value] = $attempt();
		}

		return $value;
	}

	// Whether a provisional value made so for these reasons may still be reused within its generation: every guard among
	// them is open, so it would be cut again.

	/**
	 * @param list<string> $reasons
	 */
	public function valid(array $reasons): bool
	{
		foreach ($reasons as $reason) {
			if ($reason !== self::CYCLE && !isset($this->guardOpen[$reason])) {
				return false;
			}
		}

		return true;
	}

	// The questions of the question's cycle, itself included.

	/**
	 * @return list<string>
	 */
	public function cycleMembers(string $key): array
	{
		$cycle = $this->cycleOf[$key] ?? null;

		return $cycle === null ? [$key] : $this->cycles[$cycle];
	}

	public function isIdle(): bool
	{
		return $this->keys === [];
	}

	// How many questions were cut so far.
	public function cuts(): int
	{
		return $this->cuts;
	}

	// Changes each time no question is open any more: a provisional answer is valid within one generation.
	public function generation(): int
	{
		return $this->generation;
	}

	private function guardCutAt(string $key): ?int
	{
		$open = $this->guardOpen[$key] ?? [];
		if ($open === []) {
			return null;
		}

		$at = $open[count($open) - 1];
		for ($i = $at + 1, $top = count($this->keys) - 1; $i <= $top; $i++) {
			if ($this->questions[$i]) {
				return null;
			}
		}

		return $at;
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
