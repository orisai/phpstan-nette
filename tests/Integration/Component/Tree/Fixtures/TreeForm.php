<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class TreeForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('title');
		$this['code'] = new TextInput();
	}

}
