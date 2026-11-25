<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Form;

final class TracedFormMaker
{

	public static function make(): Form
	{
		$form = new Form();
		$form->addInteger('fromStatic');

		return $form;
	}

}
