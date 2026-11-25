<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Fixtures;

use Nette\Application\UI\Form;

final class NarrowingTemplateForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('fromConstructor');
	}

}
