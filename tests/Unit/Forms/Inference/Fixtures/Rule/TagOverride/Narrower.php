<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;

/**
 * A subclass of the promised class keeps every caller of the parent right.
 */
final class Narrower extends Base
{

	/** @orisai-nette-form-adds $phone Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\MobileInput */
	public function addPhone(string $phone): TextInput
	{
		return $this[$phone] = new MobileInput();
	}

}
