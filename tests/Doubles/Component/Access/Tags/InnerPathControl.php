<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;

/**
 * @orisai-nette-component-scope parent read inner
 * @orisai-nette-component-scope parent write inner-form
 */
final class InnerPathControl extends Control
{

	protected function createComponentInner(): InnerControl
	{
		return new InnerControl();
	}

}
