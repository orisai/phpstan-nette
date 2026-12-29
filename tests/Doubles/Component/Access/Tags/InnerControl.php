<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope parent any
 */
class InnerControl extends Control
{

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
