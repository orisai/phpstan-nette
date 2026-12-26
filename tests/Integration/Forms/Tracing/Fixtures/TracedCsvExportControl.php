<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor\TracedVendorExport;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor\TracedVendorForm;

final class TracedCsvExportControl extends TracedExportControl implements TracedVendorExport
{

	protected function createComponentExport(): Form
	{
		return new TracedVendorForm();
	}

}
