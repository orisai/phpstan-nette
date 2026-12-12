<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;

interface ClosedOverrideHasForm
{

	public function createComponentForm(): UiForm;

}
