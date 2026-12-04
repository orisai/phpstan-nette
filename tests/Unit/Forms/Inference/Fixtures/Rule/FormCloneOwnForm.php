<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

class FormCloneOwnForm extends Form
{

	public function __clone()
	{
	}

}
