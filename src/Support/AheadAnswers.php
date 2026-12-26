<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

/**
 * Stored answers a worker of the pre-analysis settles as a job of its own.
 */
interface AheadAnswers
{

	/**
	 * @return list<string> asked by many units, settled before the units are walked
	 */
	public function questions(): array;

	/**
	 * @return list<string> asked by no unit but by the analysis, settled after the units of a build from nothing
	 */
	public function lateQuestions(): array;

	public function settle(string $question): void;

}
