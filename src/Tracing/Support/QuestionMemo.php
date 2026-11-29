<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function array_key_exists;
use function explode;

// The in-process memo of values computed in frames of the open questions, so no memo holds a value that depends on which
// question ran first. A value computed with no question cut beneath it, not provisional, and consulting no question cut
// where it ran is kept for the process; any other only within the generation it was computed in, and only where the
// questions it consulted are cut as they were. Taking a value records into the open frame what computing it recorded:
// the questions it consulted are asked again (a cut one joins its cycle as a fresh ask would) and a provisional value
// makes the frame provisional. A provisional value computed with no question open is computed again at once, the cycle
// that made it provisional known by then.
final class QuestionMemo
{

	private OpenQuestions $questions;

	/** @var array<string, array{mixed, int|null, array<string, bool>, list<string>}> */
	private array $entries = [];

	public function __construct(OpenQuestions $questions)
	{
		$this->questions = $questions;
	}

	/**
	 * @return array{bool, mixed}
	 */
	public function take(string $key): array
	{
		if (!array_key_exists($key, $this->entries)) {
			return [false, null];
		}

		[$value, $generation, $consulted, $taint] = $this->entries[$key];
		if ($generation !== null) {
			if ($generation !== $this->questions->generation() || !$this->questions->valid($taint)) {
				unset($this->entries[$key]);

				return [false, null];
			}

			foreach ($consulted as $question => $cut) {
				if ($this->questions->isCut($question) !== $cut) {
					return [false, null];
				}
			}
		} else {
			foreach ($consulted as $question => $_) {
				if ($this->questions->isCut($question)) {
					return [false, null];
				}
			}
		}

		foreach ($consulted as $question => $_) {
			$this->questions->ask($question);
		}

		if ($taint !== []) {
			$this->questions->taint($taint);
		}

		return [true, $value];
	}

	/**
	 * @param mixed $value
	 * @param array<string, bool> $consulted the questions the value depends on, true for each cut where it ran
	 * @param list<string> $taint
	 */
	private function keep(string $key, $value, int $generation, array $consulted, array $taint): void
	{
		$cut = false;
		foreach ($consulted as $isCut) {
			$cut = $cut || $isCut;
		}

		$this->entries[$key] = [$value, $taint === [] && !$cut ? null : $generation, $consulted, $taint];
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function remember(string $key, callable $compute)
	{
		return $this->questions->settling(fn (): array => $this->rememberOnce($key, $compute));
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return array{T, bool}
	 */
	private function rememberOnce(string $key, callable $compute): array
	{
		[$found, $value] = $this->take($key);
		if ($found) {
			return [$value, false];
		}

		$generation = $this->questions->generation();
		$this->questions->enter("\0memo\0" . $key, false);
		$this->questions->computing('memo ' . explode("\0", $key . "\0\0")[1]);
		try {
			$value = $compute();
		} finally {
			[$settled, $consulted] = $this->questions->leave();
		}

		$taint = $this->questions->lastTaint();
		foreach ($this->questions->lastCut() as $question) {
			$consulted[$question] = true;
		}

		$this->keep($key, $value, $generation, $consulted, $taint);

		return [$value, !$settled];
	}

}
