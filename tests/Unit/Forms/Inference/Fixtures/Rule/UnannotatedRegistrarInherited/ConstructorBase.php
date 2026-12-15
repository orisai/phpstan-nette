<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

class ConstructorBase extends RawForm
{

	/** @orisai-nette-form-adds $name Nette\Forms\Controls\TextInput */
	public function __construct(string $name)
	{
		parent::__construct();
		$this->addText($name);
	}

}
