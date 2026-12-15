<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;

/**
 * The inherited tag names the second parameter, the override registers under the first.
 */
final class OtherParameter extends Base
{

	public function addLabelled(string $label, string $name): TextInput
	{
		return $this->addText($label)->setCaption($name);
	}

}
