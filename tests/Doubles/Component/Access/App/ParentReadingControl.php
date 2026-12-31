<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;

final class ParentReadingControl extends Control
{

	public function handleCopy(): void
	{
		$parent = $this->getParent();
		if ($parent instanceof OrderControl) {
			$parent['form']->setDefaults([]);
		}

		if ($parent instanceof SharingControl) {
			$parent['open']['form']->setDefaults([]);
		}
	}

}
