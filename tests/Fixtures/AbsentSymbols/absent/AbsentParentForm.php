<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

class AbsentParentForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('made');
	}

	/** @return 'made' */
	public static function told(): string
	{
		return 'made';
	}

}
