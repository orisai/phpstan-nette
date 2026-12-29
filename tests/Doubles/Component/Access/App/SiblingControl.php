<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use function assert;

final class SiblingControl extends Control
{

	public function handleCopy(ClosedPresenter $given): void
	{
		$given['order']['form']->setDefaults([]);
		$presenter = $this->getPresenter();
		assert($presenter instanceof TaggedPresenter);
		$presenter['tagged']['form']->setDefaults([]);
	}

}
