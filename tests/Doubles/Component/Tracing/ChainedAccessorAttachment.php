<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Forms\Controls\TextInput;

final class ChainedAccessorAttachment
{

	public function aDetachedControlAsksForItsFormInAChain(): void
	{
		$input = new TextInput();
		$input->getForm()->getForm();
	}

}
