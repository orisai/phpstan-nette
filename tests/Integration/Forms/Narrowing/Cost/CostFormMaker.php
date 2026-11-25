<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost;

use Nette\Application\UI\Form;

final class CostFormMaker
{

	public static function make(): Form
	{
		$form = new Form();
		$form->addText('made');

		return $form;
	}

}
