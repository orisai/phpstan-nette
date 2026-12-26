<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Support\AheadAnswers;

final class OutsideAddsAhead implements AheadAnswers
{

	private ?TracedFormShapes $shapes;

	/**
	 * @param FormShapes $shapes others than the traced ones have no questions
	 */
	public function __construct(bool $enabled, FormShapes $shapes)
	{
		$this->shapes = $enabled && $shapes instanceof TracedFormShapes ? $shapes : null;
	}

	public function questions(): array
	{
		return $this->shapes === null ? [] : $this->shapes->outsideQuestions();
	}

	public function lateQuestions(): array
	{
		return [];
	}

	public function settle(string $question): void
	{
		if ($this->shapes !== null) {
			$this->shapes->settleOutside($question);
		}
	}

}
