<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class CheckedNullable extends Control
{

	public bool $enabled = true;

	public function checked(): void
	{
		if ($this->offsetExists('form')) {
			$copy = clone $this;
		}
	}

	protected function createComponentForm(): ?UiForm
	{
		return $this->enabled ? new UiForm() : null;
	}

}
