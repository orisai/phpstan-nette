<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form;

final class CallResultReadsFactory
{

	public function create(): Form
	{
		$form = new Form();
		$form->addText('t');

		return $form;
	}

	public static function make(): Form
	{
		$form = new Form();
		$form->addCheckbox('s');

		return $form;
	}

}

function callResultReadsMake(): Form
{
	$form = new Form();
	$form->addSelect('f');

	return $form;
}
