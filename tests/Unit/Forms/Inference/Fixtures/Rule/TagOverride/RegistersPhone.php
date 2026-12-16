<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;

interface RegistersPhone
{

	/** @orisai-nette-form-adds $name Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\PhoneInput */
	public function addPhone(string $name): TextInput;

}
