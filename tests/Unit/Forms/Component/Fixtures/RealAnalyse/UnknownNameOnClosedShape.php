<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\RealAnalyse;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class UnknownNameOnClosedShape
{

	public function go(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form['nope'];
	}

}
