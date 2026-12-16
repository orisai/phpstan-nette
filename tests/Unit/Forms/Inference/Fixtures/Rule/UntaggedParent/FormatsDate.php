<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Nette\Forms\Controls\DateTimeControl;

final class FormatsDate extends DateTimeControl
{

	/** @orisai-nette-form-read-by-arg *=bool */
	public function setFormat(string $format): static
	{
		return $this;
	}

}
