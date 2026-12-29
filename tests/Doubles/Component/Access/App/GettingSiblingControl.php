<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Closure;
use Nette\Application\UI\Control;

final class GettingSiblingControl extends Control
{

	/**
	 * @param array<GivingControl> $all
	 */
	public function handleDefault(GivingControl $given, array $all): void
	{
		$given->getForm()->setDefaults([]);
		foreach ($all as $one) {
			$one['form']->setDefaults([]);
		}

		Closure::bind(function (): void {
			$this['form']->setDefaults([]);
		}, $given, GivingControl::class)();
	}

}
