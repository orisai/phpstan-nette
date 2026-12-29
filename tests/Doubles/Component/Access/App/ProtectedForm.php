<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-generic
 */
class ProtectedForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addProtection();
	}

}
