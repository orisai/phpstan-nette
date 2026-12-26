<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor;

use Nette\Application\UI\Form;

class TracedVendorForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('delimiter');
	}

}
