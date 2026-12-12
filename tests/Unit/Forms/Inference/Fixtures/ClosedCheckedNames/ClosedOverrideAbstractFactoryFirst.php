<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

final class ClosedOverrideAbstractFactoryFirst extends ClosedOverrideAbstractFactory
{

	protected function createComponentForm(): IComponent
	{
		return new UiForm();
	}

}
