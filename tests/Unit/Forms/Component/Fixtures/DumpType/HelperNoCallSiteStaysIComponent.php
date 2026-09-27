<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class HelperNoCallSiteStaysIComponent extends Control
{

	public function renderForm(AppForm $form): void
	{
		dumpType($form['x']); // => Nette\ComponentModel\IComponent
	}

}
