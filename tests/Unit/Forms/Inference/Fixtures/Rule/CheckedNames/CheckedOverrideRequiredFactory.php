<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\ComponentModel\IComponent;

trait CheckedOverrideRequiredFactory
{

	abstract protected function createComponentForm(): IComponent;

}
