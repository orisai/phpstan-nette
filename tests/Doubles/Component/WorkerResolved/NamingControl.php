<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

final class NamingControl extends \Nette\Application\UI\Control
{

	use AddsByName;

	public function render(): void
	{
		$this['named']->getName();
	}

}
