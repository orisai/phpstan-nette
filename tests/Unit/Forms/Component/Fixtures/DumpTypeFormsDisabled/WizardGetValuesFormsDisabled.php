<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeFormsDisabled;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MyWizard;
use function PHPStan\dumpType;

final class WizardGetValuesFormsDisabled
{

	public function values(MyWizard $wizard): void
	{
		dumpType($wizard->getValues()); // => array<int, mixed>
	}

}
