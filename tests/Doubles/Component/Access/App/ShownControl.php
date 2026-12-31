<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope parent read form
 */
final class ShownControl extends Control
{

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
