<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;

trait Conflicting
{

	/** @orisai-nette-form-adds $name Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\PhoneInput */
	abstract public function addConflicting(string $name): TextInput;

}
