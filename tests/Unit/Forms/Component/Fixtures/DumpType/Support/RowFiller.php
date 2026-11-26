<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class RowFiller
{

	public function __invoke(FormContainer $row): void
	{
		$row->addText('invoked');
	}

}
