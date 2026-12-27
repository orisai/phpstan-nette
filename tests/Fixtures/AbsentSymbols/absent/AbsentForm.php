<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

class AbsentForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('made');
	}

}
