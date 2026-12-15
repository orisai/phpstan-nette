<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

abstract class AbstractBase extends RawForm
{

	/** @orisai-nette-form-adds $name */
	abstract public function addPhone(string $name): TextInput;

}
