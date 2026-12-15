<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneEmptyStatementForm extends Form
{

	public function __clone()
	{
		;
	}

}
