<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;

final class ClosedOverrideAnonymousMaker
{

	public function make(): ClosedOverrideAnonymous
	{
		return new class extends ClosedOverrideAnonymous {

			protected function createComponentForm(): UiForm
			{
				return new UiForm();
			}

		};
	}

}
