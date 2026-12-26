<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

/**
 * Stored answers many units of the pre-analysis ask for: each is settled by one worker before the units are walked.
 */
interface AheadAnswers
{

	/**
	 * @return list<string>
	 */
	public function questions(): array;

	public function settle(string $question): void;

}
