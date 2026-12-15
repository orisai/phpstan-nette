<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MyWizard;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\PartlyOpaqueWizard;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\Wizard;
use function PHPStan\dumpType;

/**
 * @orisai-nette-form-wizard
 */
final class WizardUnionAndSteplessStayOpenStepless extends Wizard
{

}

final class WizardUnionAndSteplessStayOpen
{

	/**
	 * @param MyWizard|PartlyOpaqueWizard $either
	 */
	public function values($either, WizardUnionAndSteplessStayOpenStepless $stepless): void
	{
		dumpType($either->getValues()); // => array{1?: mixed, 2?: mixed}
		dumpType($stepless->getValues()); // => array<int, mixed>
	}

}
