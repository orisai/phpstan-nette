<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class CloneEndsPathFixture extends Control
{

	/** The clone of a control holding a form throws, so the access after it never runs. */
	public function aProvenCloneEndsThePath(): void
	{
		$control = new self();
		$control['form'];
		$copy = clone $control;
		$control->getPresenter();
	}

	/** The form is attached on some paths only: the clone may complete. */
	public function aPossibleCloneKeepsThePath(bool $fetch): void
	{
		$control = new self();
		if ($fetch) {
			$control['form'];
		}

		$copy = clone $control;
		$control->getPresenter();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
