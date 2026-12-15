<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneOneLineTraitForm extends Form
{

	use FormCloneOneLineTrait {
		copy as __clone;
	}

}
