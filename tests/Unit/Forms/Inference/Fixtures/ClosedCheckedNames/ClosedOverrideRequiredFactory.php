<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\ComponentModel\IComponent;

trait ClosedOverrideRequiredFactory
{

	abstract protected function createComponentForm(): IComponent;

}
