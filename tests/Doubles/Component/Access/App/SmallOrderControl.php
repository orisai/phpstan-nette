<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

final class SmallOrderControl extends OrderControl
{

	public function shrink(): void
	{
		$this['form']['note']->setDisabled();
		unset($this['form']['note']);
		$this['form']->addText('mine');
		$this['form']['mine']->setDisabled();
		$this['form']->setDefaults([]);
	}

}
