<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Fixtures;

use Nette\Application\UI\Form;

final class NarrowingTemplateMaker
{

	public static function make(): Form
	{
		$form = new Form();
		$form->addText('fromStatic');

		return $form;
	}

}
