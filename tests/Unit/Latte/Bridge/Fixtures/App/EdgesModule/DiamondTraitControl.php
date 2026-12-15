<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule;

use Nette\Application\UI\Control;

/** Two traits using one trait: each file the class declares itself in is read once. */
final class DiamondTraitControl extends Control
{

	use DiamondLeftTrait;
	use DiamondRightTrait;

	public function render(): void
	{
		$this->template->render(__DIR__ . '/../discoveryBranch.latte');
	}

}
