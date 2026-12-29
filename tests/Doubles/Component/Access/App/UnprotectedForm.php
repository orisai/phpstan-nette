<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

final class UnprotectedForm extends ProtectedForm
{

	public function __construct()
	{
		parent::__construct();
		unset($this['_token_']);
	}

}
