<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Form as UiForm;

final class DetachesForm
{

	public function detach(UiForm $form): void
	{
		$form->setParent(null);
	}

}
