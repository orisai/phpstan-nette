<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class ReadPointTraitByReference extends Control
{

	use ReadPointFilledForm;

	private function fill(Form &$form): void
	{
		$form = new Form();
	}

}
