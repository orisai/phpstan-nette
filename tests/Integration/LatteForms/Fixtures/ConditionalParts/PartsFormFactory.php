<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\ConditionalParts;

use Nette\Application\UI\Form;

final class PartsFormFactory
{

	public bool $extended = false;

	public function create(): Form
	{
		$form = new Form();
		$box = $form->addContainer('box');
		if ($this->extended) {
			$form->addText('first');
			$box->addText('inner');
		}

		return $form;
	}

	public function createPlain(): Form
	{
		$form = new Form();
		$form->addContainer('box');

		return $form;
	}

}
