<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneUnknownNamedArgument
{

	public function run(): Form
	{
		$form = new Form();
		$this->keep(missing: $form);

		return $form;
	}

	private function keep(Form $form): void
	{
	}

}
