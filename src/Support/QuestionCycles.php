<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use OriPhpstan\Trace\Support\OpenQuestions;
use function array_diff;
use function array_fill_keys;

/**
 * The cycles of questions a stored answer was computed in, known to the process reading it as to the one that met them.
 */
final class QuestionCycles
{

	/**
	 * Makes a cycle known. Where a member is open beneath another, ask() has to meet it for the taint of what is open.
	 *
	 * @param list<string> $cycle
	 */
	public static function know(OpenQuestions $questions, array $cycle): void
	{
		if ($cycle === [] || array_diff($cycle, $questions->cycleMembers($cycle[0])) === []) {
			return;
		}

		$questions->detached(static function () use ($questions, $cycle): void {
			foreach ($cycle as $member) {
				$questions->enter($member);
			}

			$questions->ask($cycle[0]);
			foreach ($cycle as $_) {
				$questions->leave();
			}
		});
	}

	/**
	 * @param array<string, bool> $consulted
	 * @return array<string, bool> with every member of the cycles they are in
	 */
	public static function closed(OpenQuestions $questions, array $consulted): array
	{
		$closed = $consulted;
		foreach ($consulted as $question => $_) {
			$closed += array_fill_keys($questions->cycleMembers($question), false);
		}

		return $closed;
	}

}
