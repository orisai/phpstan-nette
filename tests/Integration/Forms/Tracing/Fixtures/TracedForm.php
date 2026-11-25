<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Form;

final class TracedForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addEmail('fromConstructor');
	}

}
