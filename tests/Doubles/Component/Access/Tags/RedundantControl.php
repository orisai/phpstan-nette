<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls;

/**
 * @orisai-nette-component-scope anyone|parent write
 * @orisai-nette-component-scope subclass any|read
 * @orisai-nette-component-scope parent write form
 * @orisai-nette-component-scope parent read|handle
 * @orisai-nette-component-scope parent read|handle
 * @orisai-nette-component-scope parent add
 * @orisai-nette-component-scope parent add note Controls\TextInput
 */
final class RedundantControl extends Control
{

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
