<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;

/**
 * @orisai-nette-component-scope anyone read open
 */
final class SharingControl extends Control
{

	public function reload(): void
	{
		$this['open']['form']->setDefaults([]);
	}

	protected function createComponentOpen(): OpenControl
	{
		return new OpenControl();
	}

	protected function createComponentReading(): ParentReadingControl
	{
		return new ParentReadingControl();
	}

}
