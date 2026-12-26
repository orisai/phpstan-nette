<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use OriPhpstan\Trace\Support\OpenQuestions;

/**
 * The two strata of form questions: with what methods add to a form from outside its builder, and without it beneath the
 * trace of such a method (docs/internals/forms.md, "Two strata").
 */
final class OutsideStratum
{

	/** Cut beneath a trace of outside adds. */
	public const QUESTION = "\0forms outside\0";

	/**
	 * Leaves the open frame. A value of it that asked for a form with its outside adds is a value of that stratum, and so
	 * is one of the frame around it.
	 *
	 * @return array{bool, array<string, bool>} as OpenQuestions::leave()
	 */
	public static function leave(OpenQuestions $questions): array
	{
		$left = $questions->leave();
		if (isset($left[1][self::QUESTION]) && !$questions->isCut(self::QUESTION)) {
			$questions->ask(self::QUESTION);
		}

		return $left;
	}

}
