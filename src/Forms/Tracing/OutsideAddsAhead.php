<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Support\AheadAnswers;

final class OutsideAddsAhead implements AheadAnswers
{

	private bool $enabled;

	private TracedFormShapes $shapes;

	public function __construct(bool $enabled, TracedFormShapes $shapes)
	{
		$this->enabled = $enabled;
		$this->shapes = $shapes;
	}

	public function questions(): array
	{
		return $this->enabled ? $this->shapes->outsideQuestions() : [];
	}

	public function settle(string $question): void
	{
		$this->shapes->settleOutside($question);
	}

}
